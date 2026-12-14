import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[1] / "scripts" / "deploy_staging_delta.py"
spec = importlib.util.spec_from_file_location("deploy_staging_delta", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class DeltaTests(unittest.TestCase):
    def test_delivery_baseline_ignores_pr_validation_and_cancelled_push(self):
        import io
        import json

        def run(sha, event="push", status="completed", conclusion="success", branch="staging"):
            return {
                "head_sha": sha,
                "event": event,
                "head_branch": branch,
                "status": status,
                "conclusion": conclusion,
            }

        valid = "a" * 40
        pr_only = "b" * 40
        nonancestor = "c" * 40
        cancelled = "d" * 40
        head = "e" * 40
        data = {"workflow_runs": [
            run(pr_only, event="pull_request"),
            run(cancelled, conclusion="cancelled"),
            run("f" * 40, branch="feature/test"),
            run(nonancestor),
            run(valid),
        ]}
        with mock.patch.object(module.urllib.request, "urlopen", return_value=io.BytesIO(json.dumps(data).encode())) as request:
            with mock.patch.object(module.subprocess, "run", side_effect=[
                mock.Mock(returncode=1), mock.Mock(returncode=0),
            ]) as ancestry:
                self.assertEqual(module.last_successful_base("owner/repo", head, "token"), valid)
                self.assertIn("status=success", request.call_args.args[0].full_url)
                self.assertNotIn("event=push", request.call_args.args[0].full_url)
                self.assertEqual([call.args[0][-2] for call in ancestry.call_args_list], [nonancestor, valid])

    def test_delivery_baseline_accepts_verified_manual_staging_dispatch(self):
        import io
        import json
        manual_sha = 'f' * 40
        payload = {'workflow_runs': [
            {'head_sha': manual_sha, 'event': 'workflow_dispatch',
             'head_branch': 'staging', 'status': 'completed', 'conclusion': 'success'},
        ]}
        with mock.patch.object(module.urllib.request, 'urlopen',
                               return_value=io.BytesIO(json.dumps(payload).encode())):
            with mock.patch.object(module.subprocess, 'run', return_value=mock.Mock(returncode=0)):
                self.assertEqual(module.last_successful_base('owner/repo', 'a' * 40, 'token'), manual_sha)
    def test_automatic_baseline_ignores_old_and_manual_deliveries(self):
        import io
        import json
        def run(sha, name, event):
            return dict(head_sha=sha, name=name, event=event, head_branch="staging",
                        status="completed", conclusion="success")
        old = run("a" * 40, "Old scoped workflow", "push")
        manual = run("b" * 40, "Old scoped workflow", "workflow_dispatch")
        valid = run("c" * 40, module.AUTOMATIC_WORKFLOW, "push")
        for runs, expected in (([manual, old], module.INITIAL_DELTA_BASE), ([manual, old, valid], "c" * 40), ([run("e" * 40, module.AUTOMATIC_WORKFLOW, "workflow_dispatch")], "e" * 40)):
            with mock.patch.object(module.urllib.request, "urlopen", return_value=io.BytesIO(json.dumps({"workflow_runs": runs}).encode())):
                with mock.patch.object(module.subprocess, "run", return_value=mock.Mock(returncode=0)):
                    self.assertEqual(module.last_successful_base("shop/test", "d" * 40, "token", automatic=True), expected)

    def test_automatic_only_copies_pending_git_delta(self):
        import json
        import os
        with tempfile.TemporaryDirectory() as root:
            original = os.getcwd()
            os.chdir(root)
            try:
                for slug in ("taxocommerce-images", "taxocommerce-templates", "taxocommerce-core", "taxocommerce-connections", module.BOOKINGS_PILOT):
                    Path(slug).mkdir()
                    (Path(slug) / (slug + ".php")).write_text("<?php")
                output = Path(root) / "output"
                with mock.patch.dict(os.environ, {
                    "GITHUB_REPOSITORY": "shop/test", "GITHUB_TOKEN": "fake",
                    "GITHUB_OUTPUT": str(output), "TAXOCOMMERCE_AUTO_DELIVERY": "1",
                    "TAXOCOMMERCE_FULL_SYNC": "0", "TAXOCOMMERCE_TARGET_PLUGIN": "",
                }):
                    for baseline, expected in ((module.INITIAL_DELTA_BASE, ["taxocommerce-images", "taxocommerce-templates"]),
                                               ("b" * 40, ["taxocommerce-images", "taxocommerce-templates"])):
                        output.write_text("")
                        with mock.patch.object(module, "git", return_value=b"a" * 40):
                            with mock.patch.object(module, "last_successful_base", return_value=baseline):
                                with mock.patch.object(module, "changed_files", return_value={
                                    "taxocommerce-images": ["taxocommerce-images.php"],
                                    "taxocommerce-templates": ["taxocommerce-templates.php"],
                                }):
                                    module.plan()
                        data = dict(line.split("=", 1) for line in output.read_text().splitlines())
                        self.assertEqual(json.loads(data["slugs"]), expected)
                        self.assertEqual(data["sync"], "false")
                    for site in ("staging", "focazul"):
                        ftp = mock.Mock()
                        ftp.cwd.side_effect = module.ftplib.error_perm("550 absent")
                        module.upload_plugin(ftp, site, "taxocommerce-tasks", ["taxocommerce-tasks.php"], required=False)
                        ftp.mkd.assert_not_called()
                        ftp.storbinary.assert_not_called()
                        with self.assertRaises(RuntimeError):
                            module.upload_plugin(ftp, site, "taxocommerce-core", ["taxocommerce-core.php"], required=True)
            finally:
                os.chdir(original)

    def test_automatic_batch_uses_only_changed_files_and_keeps_failures_visible(self):
        with mock.patch.dict("os.environ", {"TAXOCOMMERCE_AUTO_DELIVERY": "1", "TAXOCOMMERCE_TARGET_PLUGIN": ""}):
            with mock.patch.object(module, "changed_files", return_value={"taxocommerce-images": ["taxocommerce-images.php"], "taxocommerce-core": ["core.php"]}) as delta:
                with mock.patch.object(module, "plugin_source_files", side_effect=AssertionError("No complete plugin inspection")):
                    self.assertEqual(module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-images"), ["taxocommerce-images.php"])
                delta.assert_called_once_with("a" * 40, "b" * 40, selected_slug=None)
            ftp = mock.Mock()
            ftp.pwd.return_value = "/"
            changes = {"taxocommerce-images": ["taxocommerce-images.php"], "taxocommerce-core": ["core.php"]}
            with mock.patch.object(module, "git", return_value=b"b" * 40), mock.patch.object(module, "changed_files", return_value=changes), mock.patch.object(module, "open_delivery_session", return_value=ftp) as connect, mock.patch.object(module, "upload_plugin", side_effect=[RuntimeError("File error"), None]) as copy:
                with self.assertRaises(RuntimeError):
                    module.deploy_many("a" * 40, "staging", ["taxocommerce-images", "taxocommerce-core"])
                connect.assert_called_once_with("staging")
                self.assertEqual(copy.call_count, 2)
                self.assertEqual([call.args[2] for call in copy.call_args_list], ["taxocommerce-core", "taxocommerce-images"])
                self.assertEqual(ftp.cwd.call_count, 2)
                ftp.close.assert_called_once()
            with mock.patch.object(module, "git", return_value=b"b" * 40), mock.patch.object(module, "changed_files", return_value=changes), mock.patch.object(module, "open_delivery_session", side_effect=RuntimeError("FTP timeout")) as connect, mock.patch.object(module, "upload_plugin") as copy:
                with self.assertRaises(RuntimeError):
                    module.deploy_many("a" * 40, "staging", list(changes))
                connect.assert_called_once_with("staging")
                copy.assert_not_called()
            with mock.patch.object(module, "open_delivery_session") as connect:
                with self.assertRaises(ValueError):
                    module.deploy_many("a" * 40, "pro", list(changes))
                connect.assert_not_called()

    def test_agile_session_connect_timeout_has_three_attempts_total(self):
        with mock.patch.dict("os.environ", {"STAGING_FTP_SERVER": "example.test", "STAGING_FTP_USERNAME": "test", "STAGING_FTP_PASSWORD": "fake"}):
            with mock.patch.object(module.ftplib, "FTP_TLS") as factory, mock.patch.object(module.time, "sleep"):
                factory.return_value.connect.side_effect = TimeoutError("timed out")
                with self.assertRaisesRegex(RuntimeError, "no further plugin connections"):
                    module.open_delivery_session("staging")
                self.assertEqual(factory.call_count, 3)
                self.assertEqual(factory.return_value.connect.call_count, 3)
                factory.return_value.login.assert_not_called()

    def test_delivery_baseline_rejects_pr_only_success(self):
        import io
        import json

        data = {"workflow_runs": [{
            "head_sha": "a" * 40, "event": "pull_request", "head_branch": "staging",
            "status": "completed", "conclusion": "success",
        }]}
        with mock.patch.object(module.urllib.request, "urlopen", return_value=io.BytesIO(json.dumps(data).encode())):
            with mock.patch.object(module.subprocess, "run") as ancestry:
                with self.assertRaises(ValueError):
                    module.last_successful_base("owner/repo", "b" * 40, "token")
                ancestry.assert_not_called()

    def test_distributable_whitelist(self):
        self.assertEqual(module.distributable("taxocommerce-core/includes/example.php"), ("taxocommerce-core", "includes/example.php"))
        self.assertEqual(
            module.distributable("taxocommerce-tasks/CHANGELOG.md"),
            ("taxocommerce-tasks", "CHANGELOG.md"),
        )
        self.assertEqual(
            module.distributable("taxocommerce-core/CHANGELOG.md"),
            ("taxocommerce-core", "CHANGELOG.md"),
        )
        for path in ("taxocommerce-core/tests/smoke.php", "taxocommerce-core/docs/CHANGELOG.md",
                     "taxocommerce-core/README.md", "taxocommerce-tasks/docs/internal.md",
                     "taxocommerce-core/.secrets", "taxocommerce-core/languages/.hidden.po",
                     "taxocommerce-core/uploads/payload.txt", "random/file.php"):
            self.assertIsNone(module.distributable(path), path)

    def test_shared_ftp_site_roots_are_isolated(self):
        self.assertEqual(
            module.remote_plugin_dir("staging", "taxocommerce-core"),
            "./staging.distribuidordeherramientas.es/wp-content/plugins/taxocommerce-core/",
        )
        self.assertEqual(
            module.remote_plugin_dir("focazul", "taxocommerce-core"),
            "./asociacionfocazul/wp-content/plugins/taxocommerce-core/",
        )
        self.assertEqual(
            module.remote_plugin_dir("staging", "taxocommerce-vocabulary"),
            "./staging.distribuidordeherramientas.es/wp-content/plugins/taxocommerce-vocabulary/",
        )
        self.assertEqual(
            module.remote_plugin_dir("focazul", "taxocommerce-templates"),
            "./asociacionfocazul/wp-content/plugins/taxocommerce-templates/",
        )
        for target, slug in (
            ("production", "taxocommerce-core"),
            ("staging", "../wp-config.php"),
        ):
            with self.assertRaises(ValueError):
                module.remote_plugin_dir(target, slug)

    def test_full_reconciliation_selects_existing_module_sources(self):
        with tempfile.TemporaryDirectory() as root:
            import os
            old = os.getcwd()
            os.chdir(root)
            try:
                Path("taxocommerce-templates/includes").mkdir(parents=True)
                Path("taxocommerce-templates/tests").mkdir()
                Path("taxocommerce-templates/taxocommerce-templates.php").write_text("<?php")
                Path("taxocommerce-templates/includes/class-tct-manual.php").write_text("<?php")
                Path("taxocommerce-templates/tests/smoke.php").write_text("<?php")
                with mock.patch.object(module, "git", return_value=(
                    b"taxocommerce-templates/taxocommerce-templates.php\\0"
                    b"taxocommerce-templates/includes/class-tct-manual.php\\0"
                    b"taxocommerce-templates/tests/smoke.php\\0"
                ).replace(b"\\0", b"\x00")):
                    self.assertEqual(
                        module.plugin_source_files("taxocommerce-templates"),
                        ["includes/class-tct-manual.php", "taxocommerce-templates.php"],
                    )
            finally:
                os.chdir(old)

    def test_billing_change_repairs_missing_required_files_without_full_family_sync(self):
        # A changelog-only update is enough to reconcile the installed Billing
        # file manifest. This recovers lost PHP includes on both test sites.
        manifest = [
            "CHANGELOG.md",
            "includes/class-seo-facturas-special-rates.php",
            "includes/seo-facturas-bootstrap.php",
            "taxocommerce-facturacion.php",
        ]
        with mock.patch.dict("os.environ", {"TAXOCOMMERCE_TARGET_PLUGIN": ""}):
            with mock.patch.object(module, "changed_files", return_value={
                "taxocommerce-facturacion": ["CHANGELOG.md"],
                "taxocommerce-redirects": ["readme.txt"],
            }):
                with mock.patch.object(module, "plugin_source_files", return_value=manifest) as files:
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-facturacion"),
                        manifest,
                    )
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-redirects"),
                        ["readme.txt"],
                    )
        files.assert_called_once_with("taxocommerce-facturacion")

    def test_optional_focazul_plugin_absent_is_not_created(self):
        ftp = mock.Mock()
        ftp.cwd.side_effect = module.ftplib.error_perm("550 no such directory")
        module.upload_plugin(ftp, "focazul", "taxocommerce-templates", ["taxocommerce-templates.php"], required=False)
        ftp.storbinary.assert_not_called()


    def test_import_export_lite_initial_install_only_on_two_test_sites(self):
        """Install the independent Lite module completely when absent on authorized sites."""
        import hashlib
        import os

        slug = "taxocommerce-import-export-lite"
        files = [slug + ".php", "includes/class-csv.php"]
        with tempfile.TemporaryDirectory() as temporary:
            original = os.getcwd()
            os.chdir(temporary)
            try:
                local = Path(slug)
                (local / "includes").mkdir(parents=True)
                (local / (slug + ".php")).write_bytes(b"<?php // entry\n")
                (local / "includes/class-csv.php").write_bytes(b"<?php // csv\n")
                digest = {
                    path.split("/")[-1]: hashlib.sha256((local / path).read_bytes()).hexdigest()
                    for path in files
                }
                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/site/wp-content/plugins/" + slug
                    attempted = [0]
                    def cwd(_path):
                        attempted[0] += 1
                        if attempted[0] == 1:
                            raise module.ftplib.error_perm("550 absent")
                    ftp.cwd.side_effect = cwd
                    checks = {}
                    def remote_hash(_ftp, filename):
                        checks[filename] = checks.get(filename, 0) + 1
                        return None if checks[filename] == 1 else digest[filename]
                    with mock.patch.object(module, "plugin_source_files", return_value=files) as manifest:
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            module.upload_plugin(ftp, target, slug, ["CHANGELOG.md"], required=False)
                    ftp.mkd.assert_called_once_with(slug)
                    manifest.assert_called_once_with(slug)
                    self.assertEqual(ftp.storbinary.call_count, len(files))
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", slug)
            finally:
                os.chdir(original)

    def test_customers_first_install_is_limited_to_staging_and_focazul_and_complete(self):
        import os
        with tempfile.TemporaryDirectory() as temp:
            old = os.getcwd()
            os.chdir(temp)
            try:
                directory = Path("taxocommerce-customers")
                directory.mkdir()
                (directory / "taxocommerce-customers.php").write_text("<?php")
                (directory / "readme.txt").write_text("Customers plugin")
                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/site/wp-content/plugins/taxocommerce-customers"
                    calls = [0]
                    def cwd(path):
                        calls[0] += 1
                        if calls[0] == 1:
                            raise module.ftplib.error_perm("550 absent")
                    ftp.cwd.side_effect = cwd
                    import hashlib
                    digests = {
                        "taxocommerce-customers.php": hashlib.sha256(b"<?php").hexdigest(),
                        "readme.txt": hashlib.sha256(b"Customers plugin").hexdigest(),
                    }
                    probes = {}
                    def remote_hash(ftp_instance, filename):
                        probes[filename] = probes.get(filename, 0) + 1
                        return None if probes[filename] == 1 else digests[filename]
                    with mock.patch.object(module, "plugin_source_files", return_value=[
                        "taxocommerce-customers.php", "readme.txt"
                    ]) as manifest:
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            module.upload_plugin(ftp, target, "taxocommerce-customers", ["readme.txt"], required=False)
                    ftp.mkd.assert_called_once_with("taxocommerce-customers")
                    manifest.assert_called_once_with("taxocommerce-customers")
                    self.assertEqual(ftp.storbinary.call_count, 2)
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", "taxocommerce-customers")
            finally:
                os.chdir(old)

    def test_database_lite_first_install_only_on_two_authorized_sites(self):
        import hashlib
        import os
        with tempfile.TemporaryDirectory() as temp:
            previous = os.getcwd()
            os.chdir(temp)
            try:
                slug = "taxocommerce-database-lite"
                folder = Path(slug)
                folder.mkdir()
                contents = {slug + ".php": b"<?php", "CHANGELOG.md": b"# Changelog"}
                for name, data in contents.items():
                    (folder / name).write_bytes(data)
                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/authorized/wp-content/plugins/" + slug
                    first = [True]
                    def cwd(path):
                        if first[0]:
                            first[0] = False
                            raise module.ftplib.error_perm("550 absent")
                    ftp.cwd.side_effect = cwd
                    probes = {}
                    def remote_hash(instance, name):
                        probes[name] = probes.get(name, 0) + 1
                        return None if probes[name] == 1 else hashlib.sha256(contents[name]).hexdigest()
                    with mock.patch.object(module, "plugin_source_files", return_value=list(contents)) as manifest:
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            module.upload_plugin(ftp, target, slug, ["CHANGELOG.md"], required=False)
                    ftp.mkd.assert_called_once_with(slug)
                    manifest.assert_called_once_with(slug)
                    self.assertEqual(ftp.storbinary.call_count, 2)
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", slug)
            finally:
                os.chdir(previous)

    def test_bookings_explicit_site_scope_and_first_install(self):
        import hashlib
        import os
        import json
        slug = module.BOOKINGS_PILOT
        with tempfile.TemporaryDirectory() as temp:
            previous = os.getcwd()
            os.chdir(temp)
            try:
                output = Path(temp) / "output"
                folder = Path(slug)
                folder.mkdir()
                contents = {slug + ".php": b"<?php", "readme.txt": b"pilot"}
                for name, data in contents.items():
                    (folder / name).write_bytes(data)
                with mock.patch.dict(os.environ, {
                    "GITHUB_REPOSITORY": "shop/test",
                    "GITHUB_TOKEN": "fake",
                    "GITHUB_OUTPUT": str(output),
                    "TAXOCOMMERCE_FULL_SYNC": "0",
                    "TAXOCOMMERCE_TARGET_PLUGIN": slug,
                }):
                    with mock.patch.object(module, "git", return_value=b"a" * 40):
                        with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                            with mock.patch.object(module, "changed_files", return_value={"taxocommerce-core": ["taxocommerce-core.php"]}):
                                module.plan()
                        data = dict(line.split("=", 1) for line in output.read_text().splitlines())
                        self.assertEqual(json.loads(data["slugs"]), [slug])
                        with mock.patch.object(module, "plugin_source_files", return_value=list(contents)):
                            self.assertEqual(module.selected_deploy_files("a" * 40, "a" * 40, slug), list(contents))
                            with self.assertRaises(ValueError):
                                module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-core")
                            with self.assertRaises(ValueError):
                                module.selected_deploy_files("a" * 40, "a" * 40, slug, full=True)
                            with mock.patch.object(module.ftplib, "FTP_TLS") as connect:
                                module.deploy("a" * 40, "staging", slug)
                                connect.assert_not_called()
                    for scope, site, other in ((slug, "focazul", "staging"), (module.BOOKINGS_STAGING, "staging", "focazul")):
                        with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": scope}):
                            with mock.patch.object(module, "plugin_source_files", return_value=list(contents)):
                                self.assertEqual(module.selected_deploy_files("a" * 40, "a" * 40, slug), list(contents))
                                with mock.patch.object(module, "git", return_value=b"a" * 40):
                                    with mock.patch.object(module.ftplib, "FTP_TLS") as connect:
                                        module.deploy("a" * 40, other, slug)
                                        connect.assert_not_called()
                            blocked = mock.Mock()
                            module.upload_plugin(blocked, other, slug, list(contents), required=True)
                            blocked.cwd.assert_not_called()
                            blocked.mkd.assert_not_called()
                            ftp = mock.Mock()
                            ftp.pwd.return_value = "/authorized/" + site + "/wp-content/plugins/" + slug
                            first = [True]
                            def cwd(path):
                                if first[0]:
                                    first[0] = False
                                    raise module.ftplib.error_perm("550 absent")
                            ftp.cwd.side_effect = cwd
                            probes = {}
                            def remote_hash(instance, name):
                                probes[name] = probes.get(name, 0) + 1
                                return None if probes[name] == 1 else hashlib.sha256(contents[name]).hexdigest()
                            with mock.patch.object(module, "plugin_source_files", return_value=list(contents)) as manifest:
                                with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                                    module.upload_plugin(ftp, site, slug, ["readme.txt"], required=True)
                            ftp.mkd.assert_called_once_with(slug)
                            manifest.assert_called_once_with(slug)
                            self.assertEqual(ftp.storbinary.call_count, 2)
                            with self.assertRaises(ValueError):
                                module.remote_plugin_dir("production", slug)
                with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": ""}):
                    blocked = mock.Mock()
                    module.upload_plugin(blocked, "staging", slug, list(contents), required=False)
                    module.upload_plugin(blocked, "focazul", slug, list(contents), required=False)
                    blocked.cwd.assert_not_called()
                    blocked.storbinary.assert_not_called()
            finally:
                os.chdir(previous)

    def test_ai_first_install_only_on_staging(self):
        import hashlib
        import os
        with tempfile.TemporaryDirectory() as temp:
            previous = os.getcwd()
            os.chdir(temp)
            try:
                slug = "taxocommerce-ai"
                folder = Path(slug)
                folder.mkdir()
                contents = {slug + ".php": b"<?php", "CHANGELOG.md": b"# Changelog"}
                for name, data in contents.items():
                    (folder / name).write_bytes(data)
                for target in ("staging",):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/authorized/wp-content/plugins/" + slug
                    first = [True]
                    def cwd(path):
                        if first[0]:
                            first[0] = False
                            raise module.ftplib.error_perm("550 absent")
                    ftp.cwd.side_effect = cwd
                    probes = {}
                    def remote_hash(instance, name):
                        probes[name] = probes.get(name, 0) + 1
                        return None if probes[name] == 1 else hashlib.sha256(contents[name]).hexdigest()
                    with mock.patch.object(module, "plugin_source_files", return_value=list(contents)) as manifest:
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            module.upload_plugin(ftp, target, slug, ["CHANGELOG.md"], required=False)
                    ftp.mkd.assert_called_once_with(slug)
                    manifest.assert_called_once_with(slug)
                    self.assertEqual(ftp.storbinary.call_count, 2)
                absent = mock.Mock()
                absent.cwd.side_effect = module.ftplib.error_perm("550 absent")
                module.upload_plugin(absent, "focazul", slug, ["CHANGELOG.md"], required=False)
                absent.mkd.assert_not_called()
                absent.storbinary.assert_not_called()
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", slug)
            finally:
                os.chdir(previous)

    def test_ticketing_lite_first_install_only_on_two_authorized_sites(self):
        import hashlib
        import os
        with tempfile.TemporaryDirectory() as temp:
            previous = os.getcwd()
            os.chdir(temp)
            try:
                slug = "taxocommerce-ticketing-lite"
                folder = Path(slug)
                folder.mkdir()
                contents = {slug + ".php": b"<?php", "CHANGELOG.md": b"# Changelog"}
                for name, data in contents.items():
                    (folder / name).write_bytes(data)
                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/authorized/wp-content/plugins/" + slug
                    first = [True]
                    def cwd(path):
                        if first[0]:
                            first[0] = False
                            raise module.ftplib.error_perm("550 absent")
                    ftp.cwd.side_effect = cwd
                    probes = {}
                    def remote_hash(instance, name):
                        probes[name] = probes.get(name, 0) + 1
                        return None if probes[name] == 1 else hashlib.sha256(contents[name]).hexdigest()
                    with mock.patch.object(module, "plugin_source_files", return_value=list(contents)) as manifest:
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            module.upload_plugin(ftp, target, slug, ["CHANGELOG.md"], required=False)
                    ftp.mkd.assert_called_once_with(slug)
                    manifest.assert_called_once_with(slug)
                    self.assertEqual(ftp.storbinary.call_count, 2)
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", slug)
            finally:
                os.chdir(previous)

    def test_ticketing_first_install_only_on_two_authorized_sites(self):
        import hashlib
        import os

        with tempfile.TemporaryDirectory() as root:
            old = os.getcwd()
            os.chdir(root)
            try:
                directory = Path("taxocommerce-ticketing")
                directory.mkdir()
                (directory / "taxocommerce-ticketing.php").write_bytes(b"<?php")
                (directory / "readme.txt").write_bytes(b"Ticketing")
                manifest = ["taxocommerce-ticketing.php", "readme.txt"]

                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/authorized/wp-content/plugins/taxocommerce-ticketing"
                    first = [True]

                    def cwd(path):
                        if first[0]:
                            first[0] = False
                            raise module.ftplib.error_perm("550 absent")

                    ftp.cwd.side_effect = cwd
                    digests = {
                        "taxocommerce-ticketing.php": hashlib.sha256(b"<?php").hexdigest(),
                        "readme.txt": hashlib.sha256(b"Ticketing").hexdigest(),
                    }
                    probes = {}

                    def read_hash(_ftp, filename):
                        probes[filename] = probes.get(filename, 0) + 1
                        return None if probes[filename] == 1 else digests[filename]

                    with mock.patch.object(module, "plugin_source_files", return_value=manifest) as all_files:
                        with mock.patch.object(module, "existing_file_hash", side_effect=read_hash):
                            module.upload_plugin(
                                ftp, target, "taxocommerce-ticketing",
                                ["readme.txt"], required=False
                            )
                    ftp.mkd.assert_called_once_with("taxocommerce-ticketing")
                    all_files.assert_called_once_with("taxocommerce-ticketing")
                    self.assertEqual(ftp.storbinary.call_count, 2)
                    self.assertFalse(any("production" in str(call) for call in ftp.mock_calls))

                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", "taxocommerce-ticketing")
            finally:
                os.chdir(old)

    def test_mail_lite_replacement_requires_existing_mail(self):
        import hashlib
        import os
        with tempfile.TemporaryDirectory() as root:
            old_cwd = os.getcwd()
            os.chdir(root)
            try:
                folder = Path("taxocommerce-mail-lite")
                folder.mkdir()
                (folder / "taxocommerce-mail-lite.php").write_bytes(b"<?php")
                expected = hashlib.sha256(b"<?php").hexdigest()
                for target in ("staging", "focazul"):
                    for legacy in (False, True):
                        ftp = mock.Mock()
                        ftp.cwd.side_effect = [module.ftplib.error_perm("550 absent"), None, None, None]
                        ftp.pwd.return_value = "/authorized/wp-content/plugins/taxocommerce-mail-lite"
                        hashes = [expected if legacy else None, None, expected]
                        with mock.patch.object(module, "plugin_source_files", return_value=["taxocommerce-mail-lite.php"]):
                            with mock.patch.object(module, "existing_file_hash", side_effect=hashes):
                                module.upload_plugin(ftp, target, "taxocommerce-mail-lite", [], required=False)
                        self.assertEqual(ftp.mkd.call_count, int(legacy))
                        self.assertEqual(ftp.storbinary.call_count, int(legacy))
                        ftp.rmd.assert_not_called()
                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", "taxocommerce-mail-lite")
            finally:
                os.chdir(old_cwd)

    def test_mail_first_install_only_on_two_authorized_sites(self):
        import hashlib
        import os

        with tempfile.TemporaryDirectory() as root:
            old = os.getcwd()
            os.chdir(root)
            try:
                directory = Path("taxocommerce-mail")
                directory.mkdir()
                (directory / "taxocommerce-mail.php").write_bytes(b"<?php")
                (directory / "readme.txt").write_bytes(b"Mail")
                manifest = ["taxocommerce-mail.php", "readme.txt"]

                for target in ("staging", "focazul"):
                    ftp = mock.Mock()
                    ftp.pwd.return_value = "/authorized/wp-content/plugins/taxocommerce-mail"
                    first = [True]

                    def cwd(path):
                        if first[0]:
                            first[0] = False
                            raise module.ftplib.error_perm("550 absent")

                    ftp.cwd.side_effect = cwd
                    digests = {
                        "taxocommerce-mail.php": hashlib.sha256(b"<?php").hexdigest(),
                        "readme.txt": hashlib.sha256(b"Mail").hexdigest(),
                    }
                    probes = {}

                    def read_hash(_ftp, filename):
                        probes[filename] = probes.get(filename, 0) + 1
                        return None if probes[filename] == 1 else digests[filename]

                    with mock.patch.object(module, "plugin_source_files", return_value=manifest) as all_files:
                        with mock.patch.object(module, "existing_file_hash", side_effect=read_hash):
                            module.upload_plugin(
                                ftp, target, "taxocommerce-mail",
                                ["readme.txt"], required=False
                            )
                    ftp.mkd.assert_called_once_with("taxocommerce-mail")
                    all_files.assert_called_once_with("taxocommerce-mail")
                    self.assertEqual(ftp.storbinary.call_count, 2)
                    self.assertFalse(any("production" in str(call) for call in ftp.mock_calls))

                with self.assertRaises(ValueError):
                    module.remote_plugin_dir("production", "taxocommerce-mail")
            finally:
                os.chdir(old)

    def test_upload_core_checks_correct_site_without_writing_other_site(self):
        ftp = mock.Mock()
        ftp.pwd.return_value = "/asociacionfocazul/wp-content/plugins/taxocommerce-core"
        with mock.patch.object(module, "existing_file_hash", return_value="present"):
            module.upload_plugin(ftp, "focazul", "taxocommerce-core", [], required=True)
        ftp.cwd.assert_called_once_with(
            "./asociacionfocazul/wp-content/plugins/taxocommerce-core/"
        )
        ftp.storbinary.assert_not_called()

    def test_reconcile_core_uses_one_source_tree_for_both_sites(self):
        ftp = mock.Mock()
        ftp.pwd.return_value = "/"
        files = ["taxocommerce-core.php", "includes/menu.php", "languages/core.mo"]
        with mock.patch.dict("os.environ", {
            "STAGING_FTP_SERVER": "ftps.example.test",
            "STAGING_FTP_USERNAME": "test-user",
            "STAGING_FTP_PASSWORD": "test-password",
        }):
            with mock.patch.object(module, "core_source_files", return_value=files):
                with mock.patch.object(module.ftplib, "FTP_TLS", return_value=ftp):
                    with mock.patch.object(module, "upload_plugin") as upload:
                        module.reconcile_core()
        self.assertEqual([x.args[1:] for x in upload.call_args_list], [
            ("staging", "taxocommerce-core", files),
            ("focazul", "taxocommerce-core", files),
        ])
        self.assertTrue(all(x.kwargs["required"] for x in upload.call_args_list))
        self.assertEqual(ftp.cwd.call_args_list, [mock.call("/"), mock.call("/")])
        ftp.prot_p.assert_called_once()

    def test_core_source_manifest_excludes_tests_and_hidden_files(self):
        with tempfile.TemporaryDirectory() as root:
            import os
            old = os.getcwd()
            os.chdir(root)
            try:
                Path("taxocommerce-core/includes").mkdir(parents=True)
                Path("taxocommerce-core/tests").mkdir()
                Path("taxocommerce-core/taxocommerce-core.php").write_text("<?php")
                Path("taxocommerce-core/includes/menu.php").write_text("<?php")
                Path("taxocommerce-core/CHANGELOG.md").write_text("# note")
                Path("taxocommerce-core/tests/test.php").write_text("<?php")
                with mock.patch.object(module, "git", return_value=(
                    b"taxocommerce-core/taxocommerce-core.php\\0"
                    b"taxocommerce-core/includes/menu.php\\0"
                    b"taxocommerce-core/tests/test.php\\0"
                    b"taxocommerce-core/CHANGELOG.md\\0"
                ).replace(b"\\0", b"\x00")):
                    self.assertEqual(module.core_source_files(), [
                        "CHANGELOG.md", "includes/menu.php", "taxocommerce-core.php"
                    ])
            finally:
                os.chdir(old)

    def test_remote_stale_versions_cannot_be_hidden_by_successful_git_baseline(self):
        import json
        import os
        with tempfile.TemporaryDirectory() as root:
            output = Path(root) / "outputs"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_REMOTE_VERIFY": "1",
                "TAXOCOMMERCE_TARGET_PLUGIN": "",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={}):
                            with mock.patch.object(module, "remote_plugin_entrypoint_drift",
                                                   return_value=["taxocommerce-auditor", "taxocommerce-vocabulary"]):
                                module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-auditor", "taxocommerce-vocabulary"])
            self.assertEqual(data["count"], "2")
            self.assertEqual(data["sync"], "true")
            self.assertEqual(data["core"], "false")

    def test_remote_scan_never_probes_pro_or_creates_missing_plugins(self):
        import hashlib
        import os
        with tempfile.TemporaryDirectory() as root:
            original = os.getcwd()
            os.chdir(root)
            try:
                for slug in ("taxocommerce-core", "taxocommerce-vocabulary", "taxocommerce-connections"):
                    Path(slug).mkdir()
                    (Path(slug) / (slug + ".php")).write_bytes(slug.encode())
                ftp = mock.Mock()
                ftp.pwd.return_value = "/ftp-home"
                observed = []
                def enter_directory(path):
                    observed.append(path)
                    if "asociacionfocazul" in path and "taxocommerce-vocabulary" in path:
                        raise module.ftplib.error_perm("550 plugin absent")
                ftp.cwd.side_effect = enter_directory
                def remote_hash(ftp_arg, name):
                    if name == "taxocommerce-vocabulary.php":
                        return "stale"
                    slug = name[:-4]
                    return hashlib.sha256((Path(slug) / name).read_bytes()).hexdigest()

                with mock.patch.dict(os.environ, {
                    "STAGING_FTP_SERVER": "example.test",
                    "STAGING_FTP_USERNAME": "test",
                    "STAGING_FTP_PASSWORD": "fake",
                }):
                    with mock.patch.object(module.ftplib, "FTP_TLS", return_value=ftp):
                        with mock.patch.object(module, "existing_file_hash", side_effect=remote_hash):
                            result = module.remote_plugin_entrypoint_drift()
                self.assertEqual(result, ["taxocommerce-vocabulary"])
                self.assertFalse(any("production" in path for path in observed))
                self.assertFalse(any("taxocommerce-connections" in path for path in observed))
                ftp.storbinary.assert_not_called()
                ftp.mkd.assert_not_called()
            finally:
                os.chdir(original)

    def test_targeted_push_deploys_only_tasks_and_never_other_plugins(self):
        import json
        import os
        with tempfile.TemporaryDirectory() as root:
            output = Path(root) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-tasks",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="b" * 40):
                        with mock.patch.object(module, "changed_files", return_value={
                            "taxocommerce-tasks": ["taxocommerce-tasks.php"],
                            "taxocommerce-core": ["taxocommerce-core.php"],
                            "taxocommerce-templates": ["taxocommerce-templates.php"],
                        }):
                            module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().strip().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-tasks"])
            self.assertEqual(data["count"], "1")
            self.assertEqual(data["sync"], "false")
            self.assertEqual(data["core"], "false")

    def test_targeted_push_cannot_skip_tasks_when_git_baseline_equals_head(self):
        import json
        import os

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-tasks",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={}):
                            module.plan()
            result = dict(row.split("=", 1) for row in output.read_text().splitlines())
            self.assertEqual(json.loads(result["slugs"]), ["taxocommerce-tasks"])
            self.assertEqual(result["count"], "1")
            self.assertEqual(result["sync"], "false")
            self.assertEqual(result["core"], "false")

    def test_targeted_delivery_checks_all_tracked_tasks_files_and_only_tasks(self):
        import os

        files = [
            "taxocommerce-tasks.php",
            "includes/class-tctasks-manuals.php",
            "languages/taxocommerce-tasks-es_ES.po",
            "languages/taxocommerce-tasks-es_ES.mo",
        ]
        with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-tasks"}):
            with mock.patch.object(module, "plugin_source_files", return_value=files) as manifest:
                with mock.patch.object(module, "changed_files", side_effect=AssertionError("git baseline must not be used")):
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-tasks"),
                        files,
                    )
            manifest.assert_called_once_with("taxocommerce-tasks")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-core")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-tasks", full=True)

    def test_scoped_dependiente_selects_only_assistant_for_gated_release(self):
        import json
        import os

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-dependiente",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={
                            "taxocommerce-templates": ["taxocommerce-templates.php"],
                            "taxocommerce-redirects-lite": ["taxocommerce-redirects-lite.php"],
                        }):
                            module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-dependiente"])
            self.assertEqual(data["count"], "1")
            self.assertEqual(data["sync"], "false")
            self.assertEqual(data["core"], "false")

        files = [
            "taxocommerce-dependiente.php",
            "includes/class-tcd-search.php",
            "templates/assistant-page.php",
            "assets/assistant-public.css",
        ]
        with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-dependiente"}):
            with mock.patch.object(module, "plugin_source_files", return_value=files) as source:
                with mock.patch.object(module, "changed_files", side_effect=AssertionError("Git baseline cannot omit required files")):
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-dependiente"),
                        files,
                    )
            source.assert_called_once_with("taxocommerce-dependiente")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-templates")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-dependiente", full=True)

    def test_scoped_system_check_isolated_and_never_touches_other_plugins(self):
        import json
        import os

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-system-check",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={
                            "taxocommerce-core": ["taxocommerce-core.php"],
                            "taxocommerce-social": ["taxocommerce-social.php"],
                        }):
                            module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().strip().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-system-check"])
            self.assertEqual(data["count"], "1")
            self.assertEqual(data["sync"], "false")
            self.assertEqual(data["core"], "false")

        files = [
            "taxocommerce-system-check.php",
            "includes/class-taxocommerce-system-check-process-owner.php",
            "includes/class-taxocommerce-system-check-processes.php",
            "readme.txt",
        ]
        with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-system-check"}):
            with mock.patch.object(module, "plugin_source_files", return_value=files) as manifest:
                with mock.patch.object(module, "changed_files", side_effect=AssertionError("Must reconcile System Check only")):
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-system-check"),
                        files,
                    )
            manifest.assert_called_once_with("taxocommerce-system-check")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-core")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-system-check", full=True)

    def test_reset_first_install_only_staging_and_entrypoint_last(self):
        import os
        slug = module.RESET_STAGING
        with mock.patch.dict("os.environ", {"TAXOCOMMERCE_AUTO_DELIVERY": "1", "TAXOCOMMERCE_TARGET_PLUGIN": ""}):
            ftp = mock.Mock()
            module.upload_plugin(ftp, "focazul", slug, [], False)
            ftp.cwd.assert_not_called()
            with mock.patch.object(module, "open_delivery_session") as connect:
                module.deploy_many("a" * 40, "focazul", [slug])
                connect.assert_not_called()
            with self.assertRaises(ValueError):
                module.upload_plugin(ftp, "pro", "taxocommerce-other", [], False)
            with tempfile.TemporaryDirectory() as temp:
                previous = os.getcwd()
                os.chdir(temp)
                try:
                    folder = Path(slug)
                    folder.mkdir()
                    for name in (slug + ".php", "z-dependency.php"):
                        (folder / name).write_bytes(b"<?php")
                    ftp = mock.Mock()
                    ftp.cwd.side_effect = [module.ftplib.error_perm("550 absent")] + [None] * 10
                    ftp.pwd.return_value = "/staging/wp-content/plugins/" + slug
                    names = [slug + ".php", "z-dependency.php"]
                    digest = module.hashlib.sha256(b"<?php").hexdigest()
                    with mock.patch.object(module, "plugin_source_files", return_value=names), mock.patch.object(module, "existing_file_hash", side_effect=[None, digest, None, digest]):
                        module.upload_plugin(ftp, "staging", slug, names, True)
                    ftp.mkd.assert_called_once_with(slug)
                    self.assertEqual([call.args[1] for call in ftp.rename.call_args_list], ["z-dependency.php", slug + ".php"])
                finally:
                    os.chdir(previous)

    def test_scoped_images_only_existing_staging_installation(self):
        import json
        import os

        slug = "taxocommerce-images"
        files = [slug + ".php", "includes/class-taxocommerce-images-maintenance.php"]
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": slug,
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={
                            "taxocommerce-core": ["taxocommerce-core.php"],
                        }):
                            module.plan()
                result = dict(line.split("=", 1) for line in output.read_text().splitlines())
                self.assertEqual(json.loads(result["slugs"]), [slug])
                self.assertEqual(result["sync"], "false")
                self.assertEqual(result["core"], "false")

                with mock.patch.object(module, "plugin_source_files", return_value=files):
                    self.assertEqual(module.selected_deploy_files("a" * 40, "a" * 40, slug), files)
                    with self.assertRaises(ValueError):
                        module.selected_deploy_files("a" * 40, "a" * 40, slug, full=True)
                    with self.assertRaises(ValueError):
                        module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-core")
                    with mock.patch.object(module, "git", return_value=b"a" * 40):
                        with mock.patch.object(module.ftplib, "FTP_TLS") as connect:
                            module.deploy("a" * 40, "focazul", slug)
                            connect.assert_not_called()
                            with self.assertRaises(ValueError):
                                module.deploy("a" * 40, "production", slug)
                            connect.assert_not_called()

                skipped = mock.Mock()
                module.upload_plugin(skipped, "focazul", slug, files, required=True)
                skipped.cwd.assert_not_called()
                skipped.storbinary.assert_not_called()

                missing = mock.Mock()
                missing.cwd.side_effect = module.ftplib.error_perm("550 missing")
                with self.assertRaises(RuntimeError):
                    module.upload_plugin(missing, "staging", slug, files, required=False)
                missing.mkd.assert_not_called()
                missing.storbinary.assert_not_called()

        workflow = (Path(__file__).resolve().parents[2] / ".github/workflows/deploy-staging.yml").read_text()
        self.assertIn("inputs.target_plugin != 'taxocommerce-images'", workflow)

    def test_scoped_core_delivery_isolated_even_when_git_baseline_equals_head(self):
        import json
        import os

        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-core",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={}):
                            module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-core"])
            self.assertEqual(data["core"], "true")
            self.assertEqual(data["count"], "1")
            self.assertEqual(data["sync"], "false")

        files = [
            "taxocommerce-core.php",
            "includes/class-taxocommerce-core.php",
            "languages/taxocommerce-core-es_ES.mo",
        ]
        with mock.patch.dict(os.environ, {"TAXOCOMMERCE_TARGET_PLUGIN": "taxocommerce-core"}):
            with mock.patch.object(module, "plugin_source_files", return_value=files) as source:
                with mock.patch.object(module, "changed_files", side_effect=AssertionError("Git baseline not allowed")):
                    self.assertEqual(
                        module.selected_deploy_files("a" * 40, "a" * 40, "taxocommerce-core"),
                        files,
                    )
            source.assert_called_once_with("taxocommerce-core")
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-core", full=True)
            with self.assertRaises(ValueError):
                module.selected_deploy_files("a" * 40, "b" * 40, "taxocommerce-suppliers")

    def test_staging_push_and_manual_workflow(self):
        workflow = (Path(__file__).resolve().parents[2] / ".github/workflows/deploy-staging.yml").read_text()
        self.assertNotIn("\n  push:\n", workflow)
        agile = (Path(__file__).resolve().parents[2] / ".github/workflows/deploy-staging-agil.yml").read_text()
        self.assertIn("name: Subida a stating + focazul agil", agile)
        self.assertIn("\n  push:\n    branches: [staging]", agile)
        self.assertIn("workflow_dispatch:", agile)
        self.assertNotIn("matrix:", agile)
        self.assertNotIn("reconcile-core", agile)
        self.assertIn("--target staging", agile)
        self.assertIn("--target focazul", agile)
        self.assertNotIn("PRO_FTP", agile)
        self.assertNotIn("\n  pull_request:\n", workflow)
        self.assertIn("workflow_dispatch:", workflow)
        self.assertIn("approve_deploy:", workflow)
        self.assertIn("    needs: authorization", workflow)
        self.assertNotIn("TAXOCOMMERCE_REMOTE_VERIFY: '1'", workflow)
        self.assertIn("target_plugin:", workflow)
        self.assertFalse((Path(__file__).resolve().parents[2] / ".github/workflows/deploy-core-staging.yml").exists())

    def test_scoped_push_uses_actual_event_changes_only(self):
        import json
        import os
        import tempfile

        with tempfile.TemporaryDirectory() as directory:
            event_path = Path(directory) / "event.json"
            examples = [
                (["taxocommerce-core/includes/class-taxocommerce-core.php"], ["taxocommerce-core"]),
                (["taxocommerce-tasks/taxocommerce-tasks.php"], ["taxocommerce-tasks"]),
                (["taxocommerce-core/taxocommerce-core.php", "taxocommerce-tasks/readme.txt"], ["taxocommerce-core", "taxocommerce-tasks"]),
                ([".github/workflows/deploy-staging.yml"], ["taxocommerce-core"]),
                (["taxocommerce-templates/taxocommerce-templates.php"], []),
            ]
            for paths, expected in examples:
                event_path.write_text(json.dumps({
                    "ref": "refs/heads/staging",
                    "commits": [{"added": paths, "modified": [], "removed": []}],
                }))
                with mock.patch.dict(os.environ, {"GITHUB_EVENT_PATH": str(event_path)}):
                    self.assertEqual(module.scoped_push_plugins(), expected)
            event_path.write_text(json.dumps({
                "ref": "refs/heads/main",
                "commits": [{"added": ["taxocommerce-core/taxocommerce-core.php"]}],
            }))
            with mock.patch.dict(os.environ, {"GITHUB_EVENT_PATH": str(event_path)}):
                with self.assertRaises(ValueError):
                    module.scoped_push_plugins()

    def test_scoped_push_reconciles_core_when_baseline_already_equals_head(self):
        import json
        import os
        import tempfile

        with tempfile.TemporaryDirectory() as directory:
            event = Path(directory) / "event.json"
            output = Path(directory) / "output"
            event.write_text(json.dumps({
                "ref": "refs/heads/staging",
                "commits": [{"modified": [".github/scripts/deploy_staging_delta.py"]}],
            }))
            with mock.patch.dict(os.environ, {
                "GITHUB_EVENT_PATH": str(event),
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
                "TAXOCOMMERCE_TARGET_PLUGIN": "auto",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="a" * 40):
                        with mock.patch.object(module, "changed_files", return_value={}):
                            module.plan()
            recorded = dict(line.split("=", 1) for line in output.read_text().splitlines())
            self.assertEqual(json.loads(recorded["slugs"]), ["taxocommerce-core"])
            self.assertEqual(recorded["core"], "true")
            self.assertEqual(recorded["count"], "1")

    def test_targeted_push_rejects_other_plugins_and_manual_full_sync(self):
        import os
        with tempfile.TemporaryDirectory() as root:
            env = {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(Path(root) / "out"),
            }
            with mock.patch.object(module, "git", return_value=b"a" * 40):
                with mock.patch.object(module, "last_successful_base", return_value="b" * 40):
                    with mock.patch.object(module, "changed_files", return_value={
                        "taxocommerce-tasks": ["taxocommerce-tasks.php"]
                    }):
                        with mock.patch.dict(os.environ, dict(env,
                            TAXOCOMMERCE_TARGET_PLUGIN="taxocommerce-templates",
                            TAXOCOMMERCE_FULL_SYNC="0")):
                            with self.assertRaises(ValueError):
                                module.plan()
                        with mock.patch.dict(os.environ, dict(env,
                            TAXOCOMMERCE_TARGET_PLUGIN="taxocommerce-tasks",
                            TAXOCOMMERCE_FULL_SYNC="1")):
                            with self.assertRaises(ValueError):
                                module.plan()

    def test_workflow_updates_do_not_trigger_unrequested_full_sync(self):
        import json
        import os
        with tempfile.TemporaryDirectory() as root:
            output = Path(root) / "output"
            with mock.patch.dict(os.environ, {
                "GITHUB_REPOSITORY": "shop/test",
                "GITHUB_TOKEN": "fake",
                "GITHUB_OUTPUT": str(output),
                "TAXOCOMMERCE_FULL_SYNC": "0",
            }):
                with mock.patch.object(module, "git", return_value=b"a" * 40):
                    with mock.patch.object(module, "last_successful_base", return_value="b" * 40):
                        with mock.patch.object(module, "changed_files",
                                               return_value={"taxocommerce-templates": ["taxocommerce-templates.php"]}):
                            module.plan()
            data = dict(line.split("=", 1) for line in output.read_text().strip().splitlines())
            self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-templates"])
            self.assertEqual(data["sync"], "false")
            self.assertEqual(data["core"], "false")

    def test_manual_full_sync_requires_explicit_opt_in(self):
        import json
        import os
        with tempfile.TemporaryDirectory() as root:
            output = Path(root) / "output"
            original = os.getcwd()
            os.chdir(root)
            try:
                Path("taxocommerce-templates").mkdir()
                Path("taxocommerce-templates/taxocommerce-templates.php").write_text("<?php")
                Path("taxocommerce-core").mkdir()
                Path("taxocommerce-core/taxocommerce-core.php").write_text("<?php")
                with mock.patch.dict(os.environ, {
                    "GITHUB_REPOSITORY": "shop/test",
                    "GITHUB_TOKEN": "fake",
                    "GITHUB_OUTPUT": str(output),
                    "TAXOCOMMERCE_FULL_SYNC": "1",
                }):
                    with mock.patch.object(module, "git", return_value=b"a" * 40):
                        with mock.patch.object(module, "last_successful_base", return_value="b" * 40):
                            with mock.patch.object(module, "changed_files", return_value={}):
                                module.plan()
                data = dict(line.split("=", 1) for line in output.read_text().strip().splitlines())
                self.assertEqual(json.loads(data["slugs"]), ["taxocommerce-core", "taxocommerce-templates"])
                self.assertEqual(data["sync"], "true")
            finally:
                os.chdir(original)

    def test_changes_include_only_real_changed_runtime_files(self):
        with tempfile.TemporaryDirectory() as temp:
            import os
            original = os.getcwd()
            os.chdir(temp)
            try:
                def git(*args):
                    subprocess.run(["git", *args], check=True, capture_output=True)
                git("init", "-q")
                git("config", "user.name", "Test")
                git("config", "user.email", "test@example.com")
                for slug in ("taxocommerce-core", "taxocommerce-vocabulary"):
                    Path(slug).mkdir()
                    (Path(slug) / (slug + ".php")).write_text("<?php\n")
                git("add", ".")
                git("commit", "-qm", "initial")
                base = subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip()
                (Path("taxocommerce-core") / "taxocommerce-core.php").write_text("<?php // updated\n")
                (Path("taxocommerce-core") / "tests").mkdir()
                (Path("taxocommerce-core") / "tests" / "smoke.php").write_text("<?php\n")
                git("add", ".")
                git("commit", "-qm", "core update")
                head = subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip()
                self.assertEqual(module.changed_files(base, head), {"taxocommerce-core": ["taxocommerce-core.php"]})
                (Path("taxocommerce-core") / "taxocommerce-core.php").unlink()
                git("add", ".")
                git("commit", "-qm", "delete core")
                deleted_head = subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip()
                self.assertIn("taxocommerce-core", module.changed_files(head, deleted_head))
                with self.assertRaises(ValueError):
                    module.changed_files(head, deleted_head, selected_slug="taxocommerce-core")
            finally:
                os.chdir(original)


if __name__ == "__main__":
    unittest.main()
