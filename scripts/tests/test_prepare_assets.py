"""Exercise asset preparation against isolated filesystem fixtures."""

import fcntl
import json
from pathlib import Path
import select
import subprocess
from tempfile import TemporaryDirectory
import unittest


SCRIPT = Path(__file__).resolve().parents[1] / 'prepare-assets.php'


class PrepareAssetsTest(unittest.TestCase):
    def setUp(self):
        temporary = TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        root = Path(temporary.name)
        self.source = root / 'application'
        self.public = self.source / 'public'
        self.build = self.public / 'build'
        self.build.mkdir(parents=True)
        (self.build / 'assets').mkdir()
        pages = self.source / 'resources/js/pages'
        pages.mkdir(parents=True)
        (pages / 'Welcome.vue').write_text('page')
        self.destination = root / 'releases'
        self.destination.mkdir()
        self.active = root / 'active'
        self.active.mkdir()
        (self.active / 'index.php').write_text('active')
        (self.public / 'index.php').write_text('new')
        self.manifest = {
            'resources/css/app.css': {'file': 'assets/app.css', 'imports': ['shared']},
            'resources/js/app.ts': {'file': 'assets/app.js', 'dynamicImports': ['resources/js/pages/Welcome.vue']},
            'resources/js/pages/Welcome.vue': {'file': 'assets/page.js', 'css': ['assets/page.css'], 'assets': ['assets/image.png']},
            'shared': {'file': 'assets/shared.js'},
        }
        for name in ['app.css', 'app.js', 'page.js', 'page.css', 'image.png', 'shared.js']:
            (self.build / 'assets' / name).write_text(name)
        self.write_manifest()

    def write_manifest(self):
        (self.build / 'manifest.json').write_text(json.dumps(self.manifest))

    def run_script(self, *arguments):
        return subprocess.run(['php', str(SCRIPT), *map(str, arguments)], capture_output=True, text=True)

    def prepare(self, release='release-1'):
        return self.run_script('prepare', self.source, self.destination, release)

    def instrument_script(self, original, replacement):
        """Add a test barrier to a private copy of the publisher."""
        contents = SCRIPT.read_text()
        self.assertEqual(contents.count(original), 1)
        instrumented = self.destination.parent / 'instrumented.php'
        instrumented.write_text(contents.replace(original, replacement))
        return instrumented

    def start_preparation(self, script, release='release-1'):
        process = subprocess.Popen(
            ['php', str(script), 'prepare', str(self.source), str(self.destination), release],
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            text=True,
        )
        self.addCleanup(self.stop_process, process)
        return process

    @staticmethod
    def stop_process(process):
        if process.poll() is None:
            process.kill()
        process.communicate(timeout=5)

    def wait_for_marker(self, process, marker):
        ready, _, _ = select.select([process.stderr], [], [], 10)
        self.assertTrue(ready, 'preparation did not reach its test barrier')
        self.assertEqual(process.stderr.readline().strip(), marker)

    def assert_existing_files_preserved(self):
        self.assertEqual((self.active / 'index.php').read_text(), 'active')
        self.assertEqual((self.destination / 'older' / 'sentinel').read_text(), 'keep')

    def create_existing_release(self):
        (self.destination / 'older').mkdir()
        (self.destination / 'older' / 'sentinel').write_text('keep')

    def assert_refused(self, result):
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn('Asset preparation failed:', result.stderr)
        self.assertFalse((self.destination / 'release-1').exists())
        self.assertEqual((self.active / 'index.php').read_text(), 'active')
        self.assertFalse(list(self.destination.glob('.staging-*')))

    def test_valid_preparation_retry_and_conflict(self):
        self.assertEqual(self.run_script('validate', self.source).returncode, 0)
        self.assertEqual(self.prepare().returncode, 0)
        completed = self.destination / 'release-1'
        self.assertEqual((completed / 'index.php').read_text(), 'new')
        self.assertEqual(self.prepare().returncode, 0)
        (self.public / 'index.php').write_text('different')
        result = self.prepare()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('different contents', result.stderr)
        self.assertEqual((completed / 'index.php').read_text(), 'new')
        self.assertEqual((self.active / 'index.php').read_text(), 'active')
        self.assertFalse(list(self.destination.glob('.staging-*')))

    def test_missing_and_malformed_manifest(self):
        (self.build / 'manifest.json').unlink()
        self.assert_refused(self.prepare())
        (self.build / 'manifest.json').write_text('{')
        self.assert_refused(self.prepare())
        (self.build / 'manifest.json').write_text('[]')
        self.assert_refused(self.prepare())

    def test_missing_entries_and_references(self):
        for key in ['resources/css/app.css', 'resources/js/app.ts', 'resources/js/pages/Welcome.vue']:
            with self.subTest(key=key):
                entry = self.manifest.pop(key)
                self.write_manifest()
                self.assert_refused(self.prepare())
                self.manifest[key] = entry
        self.write_manifest()
        (self.build / 'assets/page.css').unlink()
        self.assert_refused(self.prepare())

    def test_missing_imports_and_malformed_fields(self):
        for field in ['imports', 'dynamicImports']:
            with self.subTest(field=field):
                self.manifest['shared'][field] = ['missing']
                self.write_manifest()
                self.assert_refused(self.prepare())
                self.manifest['shared'].pop(field)
        self.manifest['shared']['css'] = 'assets/app.css'
        self.write_manifest()
        self.assert_refused(self.prepare())

    def test_unsafe_paths_and_symlink(self):
        for path in ['/etc/passwd', '../outside', 'assets/../../outside', 'C:/outside', 'assets\\outside']:
            with self.subTest(path=path):
                self.manifest['shared']['file'] = path
                self.write_manifest()
                self.assert_refused(self.prepare())
        self.manifest['shared']['file'] = 'assets/shared.js'
        self.write_manifest()
        (self.build / 'assets/shared.js').unlink()
        (self.build / 'assets/shared.js').symlink_to(self.active / 'index.php')
        self.assert_refused(self.prepare())

    def test_unsafe_release_destination_and_failed_staging(self):
        self.assertNotEqual(self.prepare('../bad').returncode, 0)
        self.assertNotEqual(self.run_script('prepare', self.source, self.public, 'release-1').returncode, 0)
        (self.destination / 'release-1').mkdir()
        (self.destination / 'release-1' / 'sentinel').write_text('keep')
        self.assertNotEqual(self.prepare().returncode, 0)
        self.assertEqual((self.destination / 'release-1' / 'sentinel').read_text(), 'keep')
        self.assertFalse(list(self.destination.glob('.staging-*')))
        self.assertEqual((self.active / 'index.php').read_text(), 'active')

    def test_destination_and_lock_symlinks_are_rejected(self):
        link = self.destination.parent / 'linked-releases'
        link.symlink_to(self.destination, target_is_directory=True)
        self.assertNotEqual(self.run_script('prepare', self.source, link, 'release-1').returncode, 0)
        (self.destination / '.prepare-assets.lock').symlink_to(self.active / 'index.php')
        self.assert_refused(self.prepare())

    def test_other_completed_and_abandoned_staging_directories_are_preserved(self):
        other = self.destination / 'release-older'
        other.mkdir()
        (other / 'sentinel').write_text('keep')
        abandoned = self.destination / '.staging-abandoned'
        abandoned.mkdir()
        (abandoned / 'sentinel').write_text('incomplete')
        self.assertEqual(self.prepare().returncode, 0)
        self.assertEqual((other / 'sentinel').read_text(), 'keep')
        self.assertEqual((abandoned / 'sentinel').read_text(), 'incomplete')

    def test_reserved_release_identifiers_are_rejected(self):
        self.create_existing_release()
        for release in ['.prepare-assets.lock', '.staging-example']:
            with self.subTest(release=release):
                result = self.prepare(release)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn('Unsafe release identifier', result.stderr)
                self.assertFalse((self.destination / release).exists())
                self.assert_existing_files_preserved()

    def test_existing_release_symlink_is_rejected(self):
        self.create_existing_release()
        (self.destination / 'release-1').symlink_to(self.active, target_is_directory=True)
        result = self.prepare()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('unsafe', result.stderr.lower())
        self.assertTrue((self.destination / 'release-1').is_symlink())
        self.assertFalse(list(self.destination.glob('.staging-*')))
        self.assert_existing_files_preserved()

    def test_concurrent_preparations_wait_for_destination_lock(self):
        self.create_existing_release()
        script = self.instrument_script(
            "    if (! flock($lock, LOCK_EX)) {",
            "    fwrite(STDERR, \"waiting for lock\\n\");\n"
            "    if (! flock($lock, LOCK_EX)) {",
        )
        with (self.destination / '.prepare-assets.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            first = self.start_preparation(script)
            second = self.start_preparation(script)
            self.wait_for_marker(first, 'waiting for lock')
            self.wait_for_marker(second, 'waiting for lock')
            self.assertFalse((self.destination / 'release-1').exists())
            self.assertFalse(list(self.destination.glob('.staging-*')))
            self.assert_existing_files_preserved()
            fcntl.flock(lock, fcntl.LOCK_UN)
            for process in (first, second):
                stdout, stderr = process.communicate(timeout=10)
                self.assertEqual(process.returncode, 0, stdout + stderr)
        self.assertEqual((self.destination / 'release-1' / 'index.php').read_text(), 'new')
        self.assertFalse(list(self.destination.glob('.staging-*')))
        self.assert_existing_files_preserved()

    def test_interruption_during_staging_never_exposes_a_completed_release(self):
        self.create_existing_release()
        script = self.instrument_script(
            '            validateAssets($temporary, $required);',
            '            fwrite(STDERR, "copy complete\\n");\n'
            '            fread(STDIN, 1);\n'
            '            validateAssets($temporary, $required);',
        )
        process = self.start_preparation(script)
        self.wait_for_marker(process, 'copy complete')
        self.assertFalse((self.destination / 'release-1').exists())
        temporary = list(self.destination.glob('.staging-*'))
        self.assertEqual(len(temporary), 1)
        self.assertEqual((temporary[0] / 'index.php').read_text(), 'new')
        process.kill()
        process.communicate(timeout=10)
        self.assertNotEqual(process.returncode, 0)
        self.assertFalse((self.destination / 'release-1').exists())
        self.assertTrue(temporary[0].is_dir())
        self.assert_existing_files_preserved()
        self.assertEqual(self.prepare().returncode, 0)
        self.assertTrue(temporary[0].is_dir())
        self.assert_existing_files_preserved()

    def test_cleanup_error_preserves_preparation_error_and_releases_lock(self):
        self.create_existing_release()
        (self.destination / 'release-1').mkdir()
        (self.destination / 'release-1' / 'sentinel').write_text('original')
        script = self.instrument_script(
            'function removeTemporary(string $path): void\n{',
            "function removeTemporary(string $path): void\n{\n    fail('simulated cleanup failure');",
        )
        process = self.start_preparation(script)
        _, stderr = process.communicate(timeout=10)
        self.assertNotEqual(process.returncode, 0)
        self.assertIn('Temporary cleanup failed: simulated cleanup failure', stderr)
        self.assertIn('Release already exists with different contents', stderr)
        with (self.destination / '.prepare-assets.lock').open('r') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        self.assertEqual((self.destination / 'release-1' / 'sentinel').read_text(), 'original')
        self.assert_existing_files_preserved()

    def test_cleanup_error_after_preparation_is_reported(self):
        self.create_existing_release()
        self.assertEqual(self.prepare().returncode, 0)
        script = self.instrument_script(
            'function removeTemporary(string $path): void\n{',
            "function removeTemporary(string $path): void\n{\n    fail('simulated cleanup failure');",
        )
        process = self.start_preparation(script)
        _, stderr = process.communicate(timeout=10)
        self.assertNotEqual(process.returncode, 0)
        self.assertIn('Asset preparation failed: simulated cleanup failure', stderr)
        with (self.destination / '.prepare-assets.lock').open('r') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        self.assertEqual((self.destination / 'release-1' / 'index.php').read_text(), 'new')
        self.assert_existing_files_preserved()


if __name__ == '__main__':
    unittest.main()
