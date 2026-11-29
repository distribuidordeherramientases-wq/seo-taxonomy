#!/usr/bin/env python3
"""External collector for the existing System Check signed REST endpoint.

No WordPress credentials, privileged hosting access, session cookies or
diagnostic requests. Only one public GET and, after a healthy probe, at most
one small signed POST. Durable pending samples are encrypted in Actions
artifacts before any failure notification is raised.
"""
import hashlib
import hmac
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time
from urllib.parse import urlsplit
import zlib

RETENTION = 35 * 86400
MAX_PENDING = 10500
BATCH = 24
NORMAL_INTERVAL = 300
MAGIC = b"TCSM1"


def config(env):
    target = env.get("SEO_MONITOR_TARGET_URL", "")
    ingest = env.get("SEO_MONITOR_INGEST_URL", "")
    secret = env.get("SEO_MONITOR_SECRET", "")
    alert = env.get("SEO_MONITOR_ALERT_URL", "")
    if len(secret) < 32:
        raise ValueError("Monitor HMAC secret missing or too short")
    for url in (target, ingest, alert):
        if not url and url == alert:
            continue
        parsed = urlsplit(url)
        if (parsed.scheme != "https" or not parsed.hostname or parsed.username
                or parsed.password or parsed.fragment
                or parsed.hostname in ("localhost", "127.0.0.1", "::1")):
            raise ValueError("Monitor endpoints must be authorized HTTPS URLs")
    if not target or not ingest or urlsplit(target).query:
        raise ValueError("Configure a public HTTPS target without query and a signed ingest URL")
    warning = int(env.get("SEO_MONITOR_WARNING_MS") or 1500)
    critical = int(env.get("SEO_MONITOR_CRITICAL_MS") or 3000)
    if not 500 <= warning <= 10000 or not warning + 500 <= critical <= 30000:
        raise ValueError("Invalid monitor thresholds")
    return {
        "target": target, "ingest": ingest, "secret": secret.encode(),
        "alert": alert, "alert_token": env.get("SEO_MONITOR_ALERT_TOKEN", ""),
        "warning": warning, "critical": critical,
        "fingerprint": hashlib.sha256(target.encode()).hexdigest(),
    }


def key(secret, label):
    return hmac.new(secret, b"taxocommerce-system-check:" + label, hashlib.sha256).digest()


def aes(data, secret, nonce, decrypt=False):
    command = ["openssl", "enc", "-aes-256-ctr", "-K",
               key(secret, b"encryption-v1").hex(), "-iv", nonce.hex(), "-nosalt"]
    if decrypt:
        command.append("-d")
    result = subprocess.run(command, input=data, capture_output=True, timeout=15, check=True)
    return result.stdout


def encode_state(state, secret):
    nonce = secrets.token_bytes(16)
    plaintext = zlib.compress(json.dumps(state, separators=(",", ":")).encode(), 6)
    encrypted = MAGIC + nonce + aes(plaintext, secret, nonce)
    return encrypted + hmac.new(key(secret, b"authentication-v1"), encrypted, hashlib.sha256).digest()


def decode_state(data, secret):
    if len(data) < 53 or len(data) > 10_000_000 or not data.startswith(MAGIC):
        raise ValueError("Invalid saved monitor state")
    body, tag = data[:-32], data[-32:]
    expected = hmac.new(key(secret, b"authentication-v1"), body, hashlib.sha256).digest()
    if not hmac.compare_digest(tag, expected):
        raise ValueError("Monitor state authentication failed; check secret rotation")
    raw = zlib.decompress(aes(body[21:], secret, body[5:21], decrypt=True))
    state = json.loads(raw)
    if state.get("version") != 1 or not isinstance(state.get("pending"), list):
        raise ValueError("Unsupported saved monitor state")
    return state


def new_state(cfg):
    return {"version": 1, "fingerprint": cfg["fingerprint"], "pending": [],
            "last": 0, "interval": NORMAL_INTERVAL, "streak": 0,
            "last_kind": "", "episode": "", "healthy_streak": 0,
            "ingest_after": 0, "ingest_failures": 0, "last_sample": None}


def due(state, now):
    return now - int(state["last"]) >= int(state["interval"]) - 30


def classify(code, exit_code, milliseconds, warning, critical):
    if exit_code or not 200 <= code < 300:
        return "unavailable"
    if milliseconds >= critical:
        return "critical_slow"
    if milliseconds >= warning:
        return "slow"
    return "ok"


def error_kind(code, exit_code):
    if exit_code in (5, 6):
        return "dns"
    if exit_code == 7:
        return "connect"
    if exit_code in (35, 51, 53, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91):
        return "tls"
    if exit_code == 28:
        return "timeout"
    if exit_code:
        return "transport"
    if 300 <= code < 400:
        return "redirect"
    return "http" if code >= 400 else ""


def probe(cfg, now, interval):
    # The configured target should be the canonical public URL. Do not follow
    # redirects, send cookies, add cache-busting parameters or make retries.
    started = time.monotonic()
    proc = subprocess.run(
        ["curl", "--silent", "--show-error", "--proto", "=https",
         "--connect-timeout", "4", "--max-time", "10", "--retry", "0",
         "--user-agent", "TaxoCommerce-System-Check/1.0",
         "--output", os.devnull, "--write-out", "%{json}", "--", cfg["target"]],
        capture_output=True, timeout=15, check=False,
    )
    try:
        metrics = json.loads(proc.stdout)
    except (ValueError, UnicodeError):
        metrics = {}
    code = int(metrics.get("http_code") or 0)
    code = code if 100 <= code <= 599 else 0
    exit_code = int(proc.returncode)
    if not metrics and not exit_code:
        exit_code = 1
    total = round(float(metrics.get("time_total") or (time.monotonic() - started)) * 1000, 1)
    def phase(field):
        value = metrics.get(field)
        return round(float(value) * 1000, 1) if value is not None and float(value) > 0 else None
    return {
        "sample_id": hashlib.sha256((cfg["fingerprint"] + ":" + str(now)).encode()).hexdigest(),
        "timestamp": now, "http_code": code, "curl_exit": exit_code,
        "response_ms": total, "ttfb_ms": phase("time_starttransfer"),
        "dns_ms": phase("time_namelookup"), "connect_ms": phase("time_connect"),
        "tls_ms": phase("time_appconnect"), "redirects": int(metrics.get("num_redirects") or 0),
        "interval_seconds": interval, "warning_ms": cfg["warning"],
        "critical_ms": cfg["critical"], "target_url": cfg["target"],
        "error": error_kind(code, exit_code),
    }


def observe(state, sample, cfg):
    """Update hysteresis/backoff and return only confirmed transitions."""
    kind = classify(sample["http_code"], sample["curl_exit"], sample["response_ms"],
                    cfg["warning"], cfg["critical"])
    event = None
    previous_kind = state["last_kind"]
    if kind == "ok":
        state["healthy_streak"] += 1
        state["streak"] = 0
        state["interval"] = NORMAL_INTERVAL
        if state["episode"] and state["healthy_streak"] >= 2:
            event = "recovered"
            state["episode"] = ""
    else:
        state["healthy_streak"] = 0
        # Slow and severely slow both count as slow, but escalation to
        # unavailable is confirmed independently.
        normalized = "unavailable" if kind == "unavailable" else "slow"
        previous = "unavailable" if previous_kind == "unavailable" else ("slow" if previous_kind in ("slow", "critical_slow") else "")
        state["streak"] = state["streak"] + 1 if previous == normalized else 1
        if state["streak"] >= 2:
            if not state["episode"] or (normalized == "unavailable" and state["episode"] != "unavailable"):
                state["episode"] = normalized
                event = normalized
        state["interval"] = 1800 if state["streak"] >= 4 else (900 if state["streak"] >= 2 else NORMAL_INTERVAL)
    state["last_kind"] = kind
    state["last"] = sample["timestamp"]
    state["last_sample"] = sample
    state["pending"].append(sample)
    state["pending"] = [s for s in state["pending"] if s["timestamp"] >= sample["timestamp"] - RETENTION][-MAX_PENDING:]
    return kind, event


def post_json(url, body, headers, timeout=6):
    # Bound both the request duration and received bytes. Never log response
    # bodies (they may contain hosting error pages or authentication details).
    command = ["curl", "--silent", "--show-error", "--proto", "=https",
               "--connect-timeout", "3", "--max-time", str(timeout),
               "--max-filesize", "65536", "--retry", "0", "--request", "POST",
               "--header", "Content-Type: application/json"]
    for header in headers:
        command += ["--header", header]
    command += ["--data-binary", "@-", "--write-out", "\n%{http_code}", "--", url]
    proc = subprocess.run(command, input=body, capture_output=True, timeout=timeout + 4, check=False)
    if proc.returncode:
        return None, None
    response, sep, status = proc.stdout.rpartition(b"\n")
    if not sep or not status.isdigit():
        return None, None
    return int(status), response


def deliver(state, cfg, now):
    if not state["pending"] or now < state["ingest_after"]:
        return "deferred"
    batch = state["pending"][:BATCH]
    payload = json.dumps({"sent_at": now, "samples": batch}, separators=(",", ":")).encode()
    signature = hmac.new(cfg["secret"], payload, hashlib.sha256).hexdigest()
    status, response = post_json(cfg["ingest"], payload, ["X-SEO-Monitor-Signature: sha256=" + signature])
    try:
        receipt = json.loads(response) if status == 200 and response else {}
    except (ValueError, UnicodeError):
        receipt = {}
    # Old receivers omit duplicates; their zero-rejection acknowledgement is
    # still accepted. New receivers explicitly account for all sample IDs.
    if not isinstance(receipt, dict):
        receipt = {}
    accounted = "duplicates" not in receipt or (isinstance(receipt.get("inserted"), int) and isinstance(receipt["duplicates"], int) and receipt["inserted"] + receipt["duplicates"] == len(batch))
    if receipt.get("ok") is True and receipt.get("rejected") == 0 and accounted:
        del state["pending"][:len(batch)]
        state["ingest_failures"] = 0
        state["ingest_after"] = 0
        return "delivered"
    state["ingest_failures"] += 1
    state["ingest_after"] = now + min(3600, 300 * (2 ** min(4, state["ingest_failures"])))
    return "deferred"


def notify(cfg, event, sample):
    if not cfg["alert"]:
        return "not_configured"
    message = {"text": "TaxoCommerce System Check: " + event,
               "event": event, "target": cfg["target"],
               "observed_at": sample["timestamp"], "http_code": sample["http_code"],
               "response_ms": sample["response_ms"], "error": sample["error"]}
    headers = []
    if cfg["alert_token"]:
        headers.append("Authorization: Bearer " + cfg["alert_token"])
    status, _ = post_json(cfg["alert"], json.dumps(message, separators=(",", ":")).encode(), headers)
    return "sent" if status is not None and 200 <= status < 300 else "failed"


def step(state, cfg, now, probe_fn=probe, deliver_fn=deliver):
    if state["fingerprint"] != cfg["fingerprint"]:
        raise ValueError("Target changed: use explicit reset and review the previous history")
    state["pending"] = [s for s in state["pending"] if s["timestamp"] >= now - RETENTION][-MAX_PENDING:]
    if not due(state, now):
        return {"result": "backoff", "event": None, "delivery": "deferred"}
    sample = probe_fn(cfg, now, int(state["interval"]))
    kind, event = observe(state, sample, cfg)
    # Important: no attempt to contact the ingest endpoint during a slow or
    # failed public request. Replaying data is itself an HTTP request.
    delivery = deliver_fn(state, cfg, now) if kind == "ok" else "deferred"
    return {"result": kind, "event": event, "delivery": delivery}


def save_state(path, state, secret):
    tmp = path.with_suffix(".tmp")
    tmp.write_bytes(encode_state(state, secret))
    tmp.replace(path)


def main():
    cfg = config(os.environ)
    directory = Path(os.environ["TCS_MONITOR_DIR"])
    directory.mkdir(parents=True, exist_ok=True)
    path = directory / "state.enc"
    outcome_path = directory / "outcome.json"
    if os.environ.get("TCS_MONITOR_RESET") == "true":
        state = new_state(cfg)
    elif path.is_file():
        state = decode_state(path.read_bytes(), cfg["secret"])
    else:
        state = new_state(cfg)
    now = int(time.time())
    try:
        outcome = step(state, cfg, now)
    finally:
        # Even an ingest exception leaves the observation and pending replay
        # persisted. The workflow uploads this encrypted file on failure.
        save_state(path, state, cfg["secret"])
    if outcome["event"]:
        outcome["notification"] = notify(cfg, outcome["event"], state["last_sample"])
    outcome_path.write_text(json.dumps(outcome), encoding="utf-8")
    # Only generic status is printed in the public repository.
    print("External monitor: " + outcome["result"] + "; synchronization: " + outcome["delivery"])


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, RuntimeError, subprocess.SubprocessError, KeyError, TypeError):
        # Do not reveal targets, tokens, request bodies, subprocess arguments or
        # exception text in public Actions logs.
        print("External monitor could not complete; check authorized configuration, saved state and runner.", file=sys.stderr)
        sys.exit(1)
