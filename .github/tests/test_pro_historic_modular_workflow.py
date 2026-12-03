"""Offline regression checks for GitHub STAGING -> PRO direct FTPS copy.

No FTP or WordPress access is used here.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
MAIN = ROOT / ".github/workflows/despliege_de_main_a_pro.yml"
ALTERNATE = ROOT / ".github/workflows/staging-a-pro-manual.yml"
COPIER = ROOT / ".github/scripts/deploy_pro_ftps_native.py"
SELECTOR = ROOT / ".github/scripts/select_pro_release_delta.py"


class ProDirectFTPWorkflowTests(unittest.TestCase):
    def test_both_workflows_are_manual_and_only_copy_directly(self):
        for workflow in (MAIN, ALTERNATE):
            yaml = workflow.read_text(encoding="utf-8")
            self.assertIn("workflow_dispatch:", yaml)
            self.assertNotIn("\n  push:", yaml)
            self.assertIn("ref: staging", yaml)
            self.assertIn("select_pro_release_delta.py --all-changed", yaml)
            self.assertIn("deploy_pro_ftps_native.py pro-delta.json", yaml)
            for key in ("FTP_SERVER", "FTP_USERNAME", "FTP_PASSWORD"):
                self.assertIn("secrets." + key, yaml)
            for indirect in (
                "deploy_pro_simple.py", "fetch_pro_installed_modules.py",
                "INSTALLED_MODULES_JSON", "deploy-active-modules", "seo-taxonomy/",
                ".taxocommerce-deploy/", "wpcom_plugin_upload", "zip -",
            ):
                self.assertNotIn(indirect, yaml)

    def test_main_remains_callable_with_exact_staging_revision(self):
        yaml = MAIN.read_text(encoding="utf-8")
        self.assertIn("name: STAGING a PRODUCCION", yaml)
        self.assertIn("workflow_call:", yaml)
        self.assertIn('test "$GITHUB_REF_NAME" = "staging"', yaml)
        self.assertIn('ACTUAL_SHA="$(git rev-parse HEAD)"', yaml)
        self.assertIn('if [ "$ACTUAL_SHA" != "$EXPECTED_SHA" ]; then', yaml)

    def test_gated_pro_selection_passes_exact_plugin_scope(self):
        workflow = MAIN.read_text(encoding="utf-8")
        selector = SELECTOR.read_text(encoding="utf-8")
        self.assertIn("TARGET_PLUGIN: ${{ inputs.target_plugin || '' }}", workflow)
        self.assertIn('--all-changed --output pro-delta.json --target-plugin "$TARGET_PLUGIN"', workflow)
        self.assertIn("selected_delta(base, head, installed, allowed, args.target_plugin)", selector)

    def test_all_changed_selector_releases_dependiente_only_when_targeted(self):
        import importlib.util
        import json
        import os
        import sys
        import tempfile
        from unittest import mock

        spec = importlib.util.spec_from_file_location("select_pro_release_delta", SELECTOR)
        selector = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(selector)

        changes = [
            "taxocommerce-dependiente/taxocommerce-dependiente.php",
            "taxocommerce-dependiente/includes/class-tcd-search.php",
            "taxocommerce-dependiente/templates/assistant-page.php",
            "taxocommerce-templates/templates/template-corp_page.php",
            "taxocommerce-redirects-lite/taxocommerce-redirects-lite.php",
        ]

        def fake_git(*args):
            if args[:2] == ("rev-parse", "HEAD"):
                return b"b" * 40
            if args[0] == "merge-base" or args[0] == "cat-file":
                return b""
            if "--diff-filter=D" in args:
                return b""
            if "--diff-filter=ACMT" in args:
                return ("\\0".join(changes) + "\\0").encode()
            raise AssertionError("Unexpected git call: " + repr(args))

        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for slug in ("taxocommerce-dependiente", "taxocommerce-templates", "taxocommerce-redirects-lite"):
                folder = root / slug
                folder.mkdir()
                (folder / (slug + ".php")).write_text("<?php", encoding="utf-8")
                (folder / "readme.txt").write_text("Plugin test", encoding="utf-8")
            (root / "taxocommerce-dependiente/includes").mkdir()
            (root / "taxocommerce-dependiente/includes/class-tcd-search.php").write_text("<?php", encoding="utf-8")
            (root / "taxocommerce-dependiente/templates").mkdir()
            (root / "taxocommerce-dependiente/templates/assistant-page.php").write_text("<?php", encoding="utf-8")
            (root / "taxocommerce-templates/templates").mkdir()
            (root / "taxocommerce-templates/templates/template-corp_page.php").write_text("<?php", encoding="utf-8")
            base = "a" * 40
            head = "b" * 40
            with mock.patch.object(selector, "git", side_effect=fake_git):
                targeted = selector.selected_delta(
                    base, head, None, None, "taxocommerce-dependiente", root=root
                )
                self.assertEqual(list(targeted), ["taxocommerce-dependiente"])
                self.assertEqual(len(targeted["taxocommerce-dependiente"]), 3)
                full = selector.selected_delta(base, head, None, None, root=root)
                self.assertEqual(
                    set(full),
                    {"taxocommerce-dependiente", "taxocommerce-templates", "taxocommerce-redirects-lite"},
                )
                with mock.patch.object(selector, "last_successful_source", return_value=base):
                    with mock.patch.dict(os.environ, {
                        "GITHUB_REPOSITORY": "shop/test",
                        "GH_TOKEN": "test",
                    }):
                        previous = Path.cwd()
                        try:
                            os.chdir(root)
                            with mock.patch.object(sys, "argv", [
                                "select_pro_release_delta.py",
                                "--all-changed",
                                "--target-plugin", "taxocommerce-dependiente",
                                "--output", str(root / "pro-delta.json"),
                            ]):
                                self.assertEqual(selector.main(), 0)
                        finally:
                            os.chdir(previous)
            selected = json.loads((root / "pro-delta.json").read_text(encoding="utf-8"))
            self.assertEqual(selected, targeted)
            self.assertEqual(list(selected), ["taxocommerce-dependiente"])

    def test_copy_only_changed_files_and_refuse_wrong_ftp_location(self):
        copier = COPIER.read_text(encoding="utf-8")
        selector = SELECTOR.read_text(encoding="utf-8")
        self.assertIn("find_live_plugin_root(ftp)", copier)
        self.assertIn("Wrong production FTPS root:", copier)
        self.assertIn("previous_exists = exists(ftp, filename)", copier)
        self.assertIn("ftp.size(temporary) != source.stat().st_size", copier)
        self.assertNotIn("retrbinary(", copier)
        self.assertIn('ftp.storbinary("STOR " + temporary', copier)
        self.assertIn('ftp.rename(temporary, filename)', copier)
        self.assertIn("Uploaded file size mismatch", copier)
        self.assertIn('SLUG = re.compile(r"taxocommerce-', selector)
        self.assertIn('git("diff",', selector)
        self.assertIn("--diff-filter=ACMT", selector)
        self.assertIn("if args.all_changed:", selector)


if __name__ == "__main__":
    unittest.main()
