import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[1] / "scripts" / "configure_staging_pilot_plugins.py"
spec = importlib.util.spec_from_file_location("pilot_plugins", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def fixture(states):
    rows = []
    for plugin, active in states.items():
        action = "deactivate" if active else "activate"
        status = "active" if active else "inactive"
        rows.append(
            f'<tr class="{status}" data-plugin="{plugin}"><td>'
            f'<a href="plugins.php?action={action}&amp;plugin={plugin}&amp;_wpnonce=test">Action</a>'
            '</td></tr>'
        )
    return '<form id="bulk-action-form"><table>' + ''.join(rows) + '</table></form>'


class FakeWordPress:
    def __init__(self, states, blocked=False):
        self.states = dict(states)
        self.actions = []
        self.blocked = blocked

    def login(self):
        if self.blocked:
            raise RuntimeError("Access denied")

    def inventory(self):
        return module.parse_inventory(fixture(self.states))

    def change(self, plugin, action, url):
        assert module.native_action_url(url, plugin, action) == url
        self.actions.append((plugin, action))
        self.states[plugin] = action == "activate"


class PilotTests(unittest.TestCase):
    def setUp(self):
        self.states = {p: True for p in module.KEEP}
        self.states["taxocommerce-tasks/taxocommerce-tasks.php"] = False
        self.states["taxocommerce-suppliers/taxocommerce-suppliers.php"] = True
        self.states["taxocommerce-images/taxocommerce-images.php"] = True
        self.states["taxocommerce-tasks-lite/taxocommerce-tasks-lite.php"] = True
        self.states["jetpack/jetpack.php"] = True
        self.states["akismet/akismet.php"] = False
        self.dir = tempfile.TemporaryDirectory()
        self.path = Path(self.dir.name) / "plugins.json"
        self.addCleanup(self.dir.cleanup)

    def test_inventory_does_not_change_anything(self):
        wp = FakeWordPress(self.states)
        result = module.run(wp, False, self.path)
        self.assertEqual(result["status"], "inventory_only")
        self.assertEqual(wp.actions, [])
        self.assertEqual(result["before"], self.states)
        self.assertEqual(json.loads(self.path.read_text())["status"], "inventory_only")

    def test_apply_only_approved_plugins(self):
        wp = FakeWordPress(self.states)
        result = module.run(wp, True, self.path)
        self.assertEqual(result["status"], "verified")
        self.assertEqual(wp.actions[0], ("taxocommerce-tasks/taxocommerce-tasks.php", "activate"))
        self.assertEqual(len(wp.actions), 4)
        self.assertTrue(all(wp.states[p] for p in module.KEEP))
        self.assertFalse(wp.states["taxocommerce-suppliers/taxocommerce-suppliers.php"])
        self.assertFalse(wp.states["taxocommerce-tasks-lite/taxocommerce-tasks-lite.php"])
        self.assertTrue(wp.states["jetpack/jetpack.php"])
        self.assertFalse(wp.states["akismet/akismet.php"])
        self.assertEqual(len(result["changes"]), 4)
        self.assertEqual(result["before"], self.states)
        self.assertEqual(result["after_last_verified"], wp.states)

    def test_missing_bookings_does_not_install_and_reports_incomplete(self):
        del self.states[module.BOOKINGS]
        wp = FakeWordPress(self.states)
        result = module.run(wp, True, self.path)
        self.assertEqual(result["status"], "incomplete_missing_plugin")
        self.assertNotIn(module.BOOKINGS, wp.states)
        self.assertEqual(result["final_plan"]["missing"], [module.BOOKINGS])

    def test_other_missing_plugin_stops_before_writes(self):
        del self.states["taxocommerce-customers/taxocommerce-customers.php"]
        wp = FakeWordPress(self.states)
        self.assertEqual(module.run(wp, True, self.path)["status"], "failed")
        self.assertEqual(wp.actions, [])

    def test_login_block_stops(self):
        wp = FakeWordPress(self.states, blocked=True)
        result = module.run(wp, True, self.path)
        self.assertEqual(result["status"], "failed")
        self.assertEqual(wp.actions, [])

    def test_no_inventory_on_login_page(self):
        with self.assertRaises(RuntimeError):
            module.parse_inventory('<form id="loginform"></form>')

    def test_native_url_is_same_host_path_plugin_action_and_nonce(self):
        plugin = module.BOOKINGS
        good = f"plugins.php?action=activate&plugin={plugin}&_wpnonce=test"
        self.assertIsNotNone(module.native_action_url(good, plugin, "activate"))
        for bad in (
            good.replace("plugins.php", "https://distribuidordeherramientas.es/wp-admin/plugins.php"),
            good.replace("plugins.php", "http://staging.distribuidordeherramientas.es/wp-admin/plugins.php"),
            good.replace("plugins.php", "https://staging.distribuidordeherramientas.es:444/wp-admin/plugins.php"),
            good.replace("plugins.php", "themes.php"),
            good.replace(plugin, "another/plugin.php"),
            good.replace("activate", "delete"),
            good.replace("&_wpnonce=test", ""),
            good + "&action=delete",
        ):
            self.assertIsNone(module.native_action_url(bad, plugin, "activate"), bad)

    def test_blocked_native_action_not_forced(self):
        wp = FakeWordPress(self.states)
        original = wp.inventory
        def inventory():
            rows = original()
            rows["taxocommerce-tasks/taxocommerce-tasks.php"]["actions"] = {}
            return rows
        wp.inventory = inventory
        self.assertEqual(module.run(wp, True, self.path)["status"], "failed")
        self.assertEqual(wp.actions, [])

    def test_unrelated_state_change_stops(self):
        wp = FakeWordPress(self.states)
        original = wp.change
        def change(plugin, action, url):
            original(plugin, action, url)
            wp.states["jetpack/jetpack.php"] = False
        wp.change = change
        result = module.run(wp, True, self.path)
        self.assertEqual(result["status"], "failed")
        self.assertEqual(len(wp.actions), 1)
        self.assertIn("pending_action", result)

    def test_wordpress_refuses_external_redirect(self):
        with self.assertRaises(RuntimeError):
            module.LocalRedirect().redirect_request(None, None, 302, "", {}, "https://distribuidordeherramientas.es/wp-admin/")

    def test_workflow_requires_manual_staging_event_for_admin(self):
        workflow = (SCRIPT.parents[1] / "workflows" / "staging-pilot-plugins.yml").read_text()
        self.assertIn("github.event_name == 'workflow_dispatch'", workflow)
        self.assertIn("github.ref == 'refs/heads/staging'", workflow)
        self.assertIn("default: false", workflow)
        self.assertNotIn("pull_request_target:", workflow)
        self.assertNotIn("FTP_PASSWORD", workflow)
        self.assertNotIn("TC_FOCAZUL", workflow)
        self.assertNotIn("PRO_SITE_URL", workflow)


if __name__ == "__main__":
    unittest.main()
