"""Validate a resolved Compose model without Docker or repository state."""

import json
from pathlib import Path
from runpy import run_path
from tempfile import TemporaryDirectory
from types import SimpleNamespace
import unittest
from unittest.mock import patch


wrapper = run_path(str(Path(__file__).resolve().parents[1] / "concurrency"))
validate_compose = wrapper["validate_compose"]
Refusal = wrapper["Refusal"]


class DatabaseEntrypointTests(unittest.TestCase):
    def setUp(self):
        temporary = TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.state = Path(temporary.name)
        (self.state / "secrets").mkdir()
        for name in ("root_password", "test_password", "app_key"):
            path = self.state / "secrets" / name
            path.touch()
            path.chmod(0o600)

        self.database = {
            "image": "mariadb:10.8.3",
            "hostname": "cm-concurrency-db",
            "environment": {
                "MARIADB_DATABASE": "car_market_concurrency",
                "MARIADB_USER": "cm_concurrency",
                "MARIADB_PASSWORD_FILE": "/run/secrets/test_password",
                "MARIADB_ROOT_PASSWORD_FILE": "/run/secrets/root_password",
                "MARIADB_ROOT_HOST": "localhost",
            },
            "command": [
                "--default-storage-engine=InnoDB",
                "--character-set-server=utf8mb4",
                "--collation-server=utf8mb4_unicode_ci",
            ],
            "secrets": self.mounts("root_password", "test_password"),
            "networks": {"concurrency": None},
            "tmpfs": ["/var/lib/mysql:rw,nosuid,nodev,size=1g"],
        }
        runner = {
            "image": "car-market-concurrency-php:local",
            "build": {"context": str(self.state / "build"), "dockerfile": "Dockerfile"},
            "working_dir": "/var/www",
            "entrypoint": ["php", "/var/www/docker/concurrency/entrypoint.php"],
            "read_only": True,
            "user": "1000:1000",
            "init": True,
            "cap_drop": ["ALL"],
            "security_opt": ["no-new-privileges:true"],
            "environment": {"CONCURRENCY_RUNNER": "1"},
            "volumes": [{
                "type": "bind", "source": str(self.state / "source"),
                "target": "/var/www", "read_only": True,
            }],
            "secrets": self.mounts("test_password", "app_key"),
            "networks": {"concurrency": None},
            "tmpfs": [
                "/var/www/storage:rw,nosuid,nodev,size=128m,mode=0700,uid=1000,gid=1000",
                "/var/www/bootstrap/cache:rw,nosuid,nodev,size=16m,mode=0700,uid=1000,gid=1000",
                "/tmp:rw,nosuid,nodev,size=128m",
            ],
        }
        self.config = {
            "name": "car-market-concurrency",
            "services": {"concurrency-db": self.database, "runner": runner},
            "networks": {"concurrency": {"name": "car-market-concurrency_concurrency", "internal": True}},
            "secrets": {
                name: {"file": str(self.state / "secrets" / name)}
                for name in ("root_password", "test_password", "app_key")
            },
        }

    @staticmethod
    def mounts(*names):
        return [{"source": name, "target": f"/run/secrets/{name}"} for name in names]

    def validate(self):
        with patch.dict(validate_compose.__globals__, {
            "run": lambda *_: json.dumps(self.config).encode(),
            "STATE": self.state,
            "os": SimpleNamespace(getuid=lambda: 1000, getgid=lambda: 1000),
        }):
            validate_compose(lock_fd=-1)

    def test_accepts_omitted_entrypoint(self):
        self.validate()

    def test_accepts_null_entrypoint(self):
        self.database["entrypoint"] = None
        self.validate()

    def test_rejects_non_null_entrypoints(self):
        for entrypoint in (["/bin/sh", "-c", "exit 0"], "/bin/sh", [], "", False, 0):
            with self.subTest(entrypoint=entrypoint):
                self.database["entrypoint"] = entrypoint
                with self.assertRaisesRegex(Refusal, r"^Unexpected database service options\.$"):
                    self.validate()

    def test_null_entrypoint_does_not_permit_other_unexpected_fields(self):
        self.database.update(entrypoint=None, working_dir="/tmp")
        with self.assertRaisesRegex(Refusal, r"^Unexpected database service options\.$"):
            self.validate()
