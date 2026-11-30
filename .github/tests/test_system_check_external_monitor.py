import hashlib
import hmac
import importlib.util
import json
from pathlib import Path
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("monitor", Path(__file__).resolve().parents[1] / "scripts/system_check_external_monitor.py")
monitor = importlib.util.module_from_spec(spec)
spec.loader.exec_module(monitor)

CFG = monitor.config({"SEO_MONITOR_TARGET_URL": "https://example.test/",
                      "SEO_MONITOR_INGEST_URL": "https://example.test/wp-json/seo-system/v1/external-monitor",
                      "SEO_MONITOR_SECRET": "a" * 64})


def sample(now, code=200, duration=300, exit_code=0):
    return {"timestamp": now, "sample_id": str(now), "http_code": code,
            "curl_exit": exit_code, "response_ms": duration, "error": monitor.error_kind(code, exit_code)}


class MonitorTests(unittest.TestCase):
    def test_backoff_and_recovery_never_post_during_incident(self):
        state = monitor.new_state(CFG)
        posts = []
        def fake_delivery(s, c, n):
            posts.append(n)
            return "delivered"
        def run(now, code, duration=300, exit_code=0):
            return monitor.step(state, CFG, now,
                                lambda cfg, timestamp, interval: sample(timestamp, code, duration, exit_code), fake_delivery)
        self.assertIsNone(run(10000, 503)["event"])
        self.assertEqual(run(10300, 503)["event"], "unavailable")
        self.assertEqual(state["interval"], 900)
        self.assertEqual(run(10600, 200)["result"], "backoff")
        self.assertFalse(posts)
        self.assertIsNone(run(11200, 200)["event"])
        self.assertEqual(run(11500, 200)["event"], "recovered")
        self.assertEqual(posts, [11200, 11500])

    def test_slow_and_escalation(self):
        state = monitor.new_state(CFG)
        def run(now, code, duration):
            return monitor.observe(state, sample(now, code, duration), CFG)
        self.assertEqual(run(10000, 200, 2000), ("slow", None))
        self.assertEqual(run(10300, 200, 4000), ("critical_slow", "slow"))
        self.assertEqual(run(11200, 503, 100), ("unavailable", None))
        self.assertEqual(run(11500, 503, 100), ("unavailable", "unavailable"))
        self.assertEqual(run(12400, 503, 100), ("unavailable", None))
        self.assertEqual(run(13300, 503, 100), ("unavailable", None))
        self.assertEqual(state["interval"], 1800)

    def test_signed_bounded_replay_and_idempotent_ack(self):
        state = monitor.new_state(CFG)
        state["pending"] = [sample(10000+i) for i in range(35)]
        def signed(url, body, headers):
            self.assertEqual(url, CFG["ingest"])
            self.assertEqual(headers, ["X-SEO-Monitor-Signature: sha256=" + hmac.new(CFG["secret"], body, hashlib.sha256).hexdigest()])
            payload = json.loads(body)
            self.assertEqual(len(payload["samples"]), monitor.BATCH)
            return 200, b'{"ok":true,"inserted":20,"duplicates":4,"rejected":0}'
        with patch.object(monitor, "post_json", side_effect=signed):
            self.assertEqual(monitor.deliver(state, CFG, 11000), "delivered")
        self.assertEqual(len(state["pending"]), 11)
        with patch.object(monitor, "post_json", return_value=(503, b"")):
            self.assertEqual(monitor.deliver(state, CFG, 11300), "deferred")
        self.assertEqual(len(state["pending"]), 11)
        self.assertGreater(state["ingest_after"], 11300)

    def test_encrypted_state_integrity(self):
        state = monitor.new_state(CFG)
        state["pending"] = [sample(10000)]
        encoded = monitor.encode_state(state, CFG["secret"])
        self.assertNotIn(b'"pending"', encoded)
        self.assertEqual(monitor.decode_state(encoded, CFG["secret"]), state)
        damaged = encoded[:-1] + bytes([encoded[-1] ^ 1])
        with self.assertRaises(ValueError):
            monitor.decode_state(damaged, CFG["secret"])
        with self.assertRaises(ValueError):
            monitor.decode_state(encoded, b"b" * 64)

    def test_invalid_config_and_error_classes(self):
        with self.assertRaises(ValueError):
            monitor.config({"SEO_MONITOR_TARGET_URL": "https://example.test/?secret=1",
                            "SEO_MONITOR_INGEST_URL": "https://example.test/",
                            "SEO_MONITOR_SECRET": "a" * 64})
        self.assertEqual(monitor.error_kind(0, 6), "dns")
        self.assertEqual(monitor.error_kind(0, 28), "timeout")
        self.assertEqual(monitor.error_kind(0, 60), "tls")
        self.assertEqual(monitor.classify(423, 0, 10, 1500, 3000), "unavailable")

    def test_no_http_during_backoff_or_slow(self):
        state = monitor.new_state(CFG)
        with patch.object(monitor, "post_json") as post:
            result = monitor.step(state, CFG, 10000, lambda c,n,i: sample(n, 200, 4000))
            self.assertEqual(result["result"], "critical_slow")
            post.assert_not_called()


if __name__ == "__main__":
    unittest.main()
