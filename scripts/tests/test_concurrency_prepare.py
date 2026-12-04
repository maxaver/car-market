"""Check the private runner build context without invoking Docker."""

from pathlib import Path
from runpy import run_path
from tempfile import TemporaryDirectory
import unittest


wrapper = run_path(str(Path(__file__).resolve().parents[1] / "concurrency"))
prepare = wrapper["prepare"]


class PreparationTests(unittest.TestCase):
    def test_build_context_contains_required_upload_configuration(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in ("app", "config", "resources", "routes", "tests", "vendor", "database/migrations", "database/factories", "database/seeders", "bootstrap", "public", "docker/concurrency", "docker/php"):
                (root / name).mkdir(parents=True, exist_ok=True)
            for name in ("vendor/autoload.php", "artisan", "composer.json", "composer.lock", "phpunit.concurrency.xml", "bootstrap/app.php", "bootstrap/providers.php", "public/index.php", "docker/concurrency/entrypoint.php", "docker/php/Dockerfile"):
                (root / name).write_text("fixture\n")
            (root / "docker/php/uploads.ini").write_text("upload_max_filesize=20M\n")
            state = root / ".concurrency"
            previous = {key: prepare.__globals__[key] for key in ("ROOT", "STATE")}
            try:
                prepare.__globals__.update(ROOT=root, STATE=state)
                prepare({})
                staged = state / "build/docker/php/uploads.ini"
                self.assertTrue(staged.is_file())
                self.assertFalse(staged.is_symlink())
                self.assertEqual(staged.read_bytes(), (root / "docker/php/uploads.ini").read_bytes())
                self.assertEqual(staged.stat().st_mode & 0o777, 0o600)
            finally:
                prepare.__globals__.update(previous)
