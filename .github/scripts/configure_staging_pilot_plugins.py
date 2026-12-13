#!/usr/bin/env python3
"""Configure only the approved STAGING service-pilot plugin profile.

Use native WordPress administrator login and nonce-protected plugin actions.
No FTP, no DB writes outside WordPress, no bypass of hosting security, no deletion.
Credentials are read from the existing STAGING CI secrets, never printed.
"""
import argparse
import http.cookiejar
import json
import os
from pathlib import Path
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

DOMAIN = "staging.distribuidordeherramientas.es"
BASE = "https://" + DOMAIN + "/"
PLUGINS = BASE + "wp-admin/plugins.php"
LOGIN = BASE + "wp-login.php"
BOOKINGS = "taxocommerce-bookings-pro/taxocommerce-bookings-pro.php"
KEEP = frozenset({
    "woocommerce/woocommerce.php",
    "taxocommerce-core/taxocommerce-core.php",
    "taxocommerce-tasks/taxocommerce-tasks.php",
    "taxocommerce-customers/taxocommerce-customers.php",
    BOOKINGS,
    "taxocommerce-google-bing/taxocommerce-google-bing.php",
    "taxocommerce-system-check/taxocommerce-system-check.php",
})
VALID_FILE = re.compile(r"[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*\.php\Z")
FAMILY = re.compile(r"taxocommerce-[a-z0-9-]+/")
MAX_HTML = 8 * 1024 * 1024


def allowed_origin(url):
    parts = urllib.parse.urlsplit(url)
    return (
        parts.scheme == "https"
        and parts.hostname == DOMAIN
        and parts.port in (None, 443)
        and parts.username is None
        and parts.password is None
    )


class LocalRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not allowed_origin(newurl):
            raise RuntimeError("STAGING request redirected outside the authorized HTTPS origin")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def native_action_url(href, plugin, action):
    url = urllib.parse.urljoin(PLUGINS, href)
    if not allowed_origin(url):
        return None
    parts = urllib.parse.urlsplit(url)
    query = urllib.parse.parse_qs(parts.query, keep_blank_values=True)
    if (
        parts.path != "/wp-admin/plugins.php"
        or query.get("plugin") != [plugin]
        or query.get("action") != [action]
        or len(query.get("_wpnonce", [])) != 1
        or not query["_wpnonce"][0]
    ):
        return None
    return url


class PluginRows(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.rows = {}
        self.current = None
        self.has_form = False

    def handle_starttag(self, tag, attrs):
        data = dict(attrs)
        if tag == "form" and data.get("id") == "bulk-action-form":
            self.has_form = True
        if tag == "tr":
            self.current = None
            plugin = data.get("data-plugin", "")
            classes = set(data.get("class", "").split())
            if not plugin or ("active" in classes) == ("inactive" in classes):
                return
            if not VALID_FILE.fullmatch(plugin) or plugin in self.rows:
                raise RuntimeError("Unexpected or duplicate plugin row")
            self.rows[plugin] = {"active": "active" in classes, "actions": {}}
            self.current = plugin
        elif tag == "a" and self.current and "href" in data:
            row = self.rows[self.current]
            action = "deactivate" if row["active"] else "activate"
            url = native_action_url(data["href"], self.current, action)
            if url:
                row["actions"][action] = url

    def handle_endtag(self, tag):
        if tag == "tr":
            self.current = None


def parse_inventory(page):
    parser = PluginRows()
    parser.feed(page)
    if not parser.has_form or "woocommerce/woocommerce.php" not in parser.rows or "taxocommerce-core/taxocommerce-core.php" not in parser.rows:
        raise RuntimeError("Cannot verify the authenticated STAGING plugins page")
    return parser.rows


def snapshot(rows):
    return {plugin: row["active"] for plugin, row in sorted(rows.items())}


def make_plan(rows):
    missing = sorted(KEEP.difference(rows))
    activate = sorted(p for p in KEEP.intersection(rows) if not rows[p]["active"])
    deactivate = sorted(p for p in rows if FAMILY.match(p) and p not in KEEP and rows[p]["active"])
    return {"missing": missing, "activate": activate, "deactivate": deactivate}


def verify_unrelated(before, after):
    if set(before) != set(after):
        raise RuntimeError("Plugin inventory changed during operation; refusing further writes")
    for plugin in before:
        if plugin not in KEEP and not FAMILY.match(plugin) and before[plugin] != after[plugin]:
            raise RuntimeError("A plugin outside the approved profile changed; refusing further writes")


class WordPress:
    def __init__(self):
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
            LocalRedirect(),
        )

    def visit(self, url, data=None):
        if not allowed_origin(url):
            raise RuntimeError("Refusing non-STAGING request")
        request = urllib.request.Request(
            url, data=data,
            headers={"User-Agent": "TaxoCommerce-STAGING-Pilot/1.0", "Cache-Control": "no-cache"},
        )
        with self.opener.open(request, timeout=25) as response:
            if not allowed_origin(response.geturl()):
                raise RuntimeError("Response left STAGING")
            blob = response.read(MAX_HTML + 1)
            if len(blob) > MAX_HTML:
                raise RuntimeError("Unexpectedly large WordPress response")
            return blob.decode(response.headers.get_content_charset() or "utf-8", "replace")

    def login(self):
        user = os.environ.get("TC_STAGING_WP_USER", "")
        password = os.environ.get("TC_STAGING_WP_PASSWORD", "")
        if not user or not password:
            raise RuntimeError("STAGING WordPress administrator credentials unavailable")
        self.visit(LOGIN)
        self.visit(LOGIN, urllib.parse.urlencode({
            "log": user, "pwd": password, "wp-submit": "Log In",
            "redirect_to": PLUGINS, "testcookie": "1",
        }).encode("utf-8"))

    def inventory(self):
        return parse_inventory(self.visit(PLUGINS))

    def change(self, plugin, action, url):
        if native_action_url(url, plugin, action) != url:
            raise RuntimeError("Missing or invalid native WordPress action")
        self.visit(url)


def write_report(path, report):
    path.parent.mkdir(parents=True, exist_ok=True)
    temp = path.with_suffix(".tmp")
    temp.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    temp.replace(path)


def safe_error(exc):
    if isinstance(exc, urllib.error.HTTPError):
        return "HTTP " + str(exc.code) + " from STAGING"
    if isinstance(exc, RuntimeError):
        return str(exc)
    return type(exc).__name__


def run(wp, apply, report_path):
    report = {"site": DOMAIN, "mode": "apply" if apply else "inventory", "status": "started", "changes": []}
    write_report(report_path, report)
    try:
        wp.login()
        rows = wp.inventory()
        before = snapshot(rows)
        report["before"] = before
        report["after_last_verified"] = before
        report["initial_plan"] = make_plan(rows)
        write_report(report_path, report)
        if not apply:
            report["status"] = "inventory_only"
            return report
        if set(report["initial_plan"]["missing"]) - {BOOKINGS}:
            raise RuntimeError("Required pilot plugins are missing; no plugin state was changed")
        # Refresh the page after every operation. This follows WP dependency
        # constraints: blocked actions are not synthesized or forced.
        for _ in range(80):
            plan = make_plan(rows)
            if not plan["activate"] and not plan["deactivate"]:
                report["final_plan"] = plan
                report["status"] = "incomplete_missing_plugin" if plan["missing"] else "verified"
                return report
            if set(plan["missing"]) - {BOOKINGS}:
                raise RuntimeError("Required plugin disappeared; stopping")
            action = "activate" if plan["activate"] else "deactivate"
            candidate = next((p for p in plan[action] if rows[p]["actions"].get(action)), None)
            if candidate is None:
                raise RuntimeError("Native plugin action unavailable; check WordPress permissions or dependencies")
            report["pending_action"] = {"plugin": candidate, "action": action}
            write_report(report_path, report)
            wp.change(candidate, action, rows[candidate]["actions"][action])
            rows = wp.inventory()
            after = snapshot(rows)
            report["after_last_verified"] = after
            verify_unrelated(before, after)
            if after.get(candidate) is not (action == "activate"):
                raise RuntimeError("WordPress did not confirm the requested plugin state")
            report["changes"].append({"plugin": candidate, "action": action, "verified": True})
            del report["pending_action"]
            write_report(report_path, report)
        raise RuntimeError("Exceeded the bounded plugin-operation limit")
    except Exception as exc:
        report["status"] = "failed"
        report["error"] = safe_error(exc)
        return report
    finally:
        write_report(report_path, report)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true", help="Apply the fixed approved profile; default inventory only")
    parser.add_argument("--report", type=Path, default=Path("staging-pilot-report/plugins.json"))
    args = parser.parse_args()
    report = run(WordPress(), args.apply, args.report)
    print("STAGING pilot: " + report["status"])
    for item in report.get("changes", []):
        print(item["action"] + ": " + item["plugin"] + " (verified)")
    for plugin in report.get("final_plan", report.get("initial_plan", {})).get("missing", []):
        print("Missing, not installed by this workflow: " + plugin)
    if "error" in report:
        print("::error::" + report["error"])
    return 0 if report["status"] in ("verified", "inventory_only") else 1


if __name__ == "__main__":
    sys.exit(main())
