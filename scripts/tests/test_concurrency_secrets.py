"""Test the wrapper's resolved secret mount rules without invoking its CLI."""

from pathlib import Path
from runpy import run_path
import unittest


wrapper = run_path(str(Path(__file__).resolve().parents[1] / "concurrency"))
validate_secret_mounts = wrapper["validate_secret_mounts"]
Refusal = wrapper["Refusal"]


def mount(source):
    return {"source": source, "target": f"/run/secrets/{source}"}


class SecretMountValidationTests(unittest.TestCase):
    def test_accepts_exact_absolute_targets_for_each_service(self):
        validate_secret_mounts("concurrency-db", [mount("root_password"), mount("test_password")])
        validate_secret_mounts("runner", [mount("test_password"), mount("app_key")])

    def test_rejects_unexpected_sources_for_each_service(self):
        for service, source in (
            ("runner", "root_password"),
            ("concurrency-db", "app_key"),
            ("runner", "unknown_password"),
        ):
            with self.subTest(service=service, source=source):
                with self.assertRaisesRegex(Refusal, r"^Unexpected secret access\.$"):
                    validate_secret_mounts(service, [mount("test_password"), mount(source)])

    def test_requires_the_exact_target_for_each_source(self):
        invalid_mounts = [
            {"source": "app_key"},
            {"source": "app_key", "target": "app_key"},
            {"source": "app_key", "target": "/run/secrets/test_password"},
            {"source": "app_key", "target": "/tmp/app_key"},
            {"source": "app_key", "target": "/run/secrets/../secrets/app_key"},
        ]
        for invalid in invalid_mounts:
            with self.subTest(mount=invalid):
                with self.assertRaisesRegex(Refusal, r"^Unexpected secret access\.$"):
                    validate_secret_mounts("runner", [mount("test_password"), invalid])

    def test_rejects_duplicate_sources_even_at_the_expected_mount_count(self):
        for service in ("concurrency-db", "runner"):
            with self.subTest(service=service):
                with self.assertRaisesRegex(Refusal, r"^Unexpected secret access\.$"):
                    validate_secret_mounts(service, [mount("test_password"), mount("test_password")])

    def test_rejects_missing_and_extra_mounts(self):
        for mounts in (
            [mount("test_password")],
            [mount("test_password"), mount("app_key"), mount("test_password")],
        ):
            with self.subTest(mounts=mounts):
                with self.assertRaisesRegex(Refusal, r"^Unexpected secret access\.$"):
                    validate_secret_mounts("runner", mounts)
