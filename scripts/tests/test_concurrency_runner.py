"""Exercise wrapper result handling without Docker or a database."""

from contextlib import ExitStack, redirect_stderr, redirect_stdout
from io import StringIO
import json
from pathlib import Path
import re
from runpy import run_path
import shutil
import subprocess
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import Mock, call, patch
import xml.etree.ElementTree as ET


wrapper = run_path(str(Path(__file__).resolve().parents[1] / "concurrency"))
lifecycle = wrapper["lifecycle"]
Refusal = wrapper["Refusal"]
ProjectContainer = wrapper["ProjectContainer"]


class TestRunnerResults(unittest.TestCase):
    def setUp(self):
        self.output = StringIO()
        contexts = ExitStack()
        self.addCleanup(contexts.close)
        contexts.enter_context(redirect_stdout(self.output))
        contexts.enter_context(redirect_stderr(self.output))
        self.runner = Mock()
        self.marker = Mock()
        network_id = "b" * 64
        self.project_containers = Mock(return_value={"db": ProjectContainer("concurrency-db", "running", network_id)})
        contexts.enter_context(patch.object(subprocess, "run", self.runner))
        contexts.enter_context(patch.dict(lifecycle.__globals__, {
            "os": Mock(fstat=Mock(return_value=Mock(st_size=0))),
            "project_containers": self.project_containers,
            "project_network": Mock(return_value=network_id),
            "validate_preparation": Mock(),
            "validate_compose": Mock(),
            "set_in_flight": self.marker,
        }))

    def result(self, status, stdout):
        self.runner.return_value = subprocess.CompletedProcess([], status, stdout, b"untrusted stderr")

    def test_success_rechecks_quiescence_before_clearing_marker(self):
        self.result(0, b"CONCURRENCY_TEST_PASSED\n")
        self.assertEqual(lifecycle("test", -1), 0)
        self.assertEqual(self.project_containers.call_count, 2)
        self.assertEqual(self.marker.call_args_list, [call(-1, True), call(-1, False)])
        args = self.runner.call_args.args[0]
        self.assertEqual(args[-6:], ["run", "--rm", "--no-deps", "-T", "runner", "test"])
        self.assertEqual(self.runner.call_args.kwargs["timeout"], 90)
        self.assertEqual(self.output.getvalue(), "InnoDB concurrency suite passed.\n")

    def test_completed_failure_returns_nonzero_and_reports_only_valid_fixture(self):
        fixture = b"concurrency:row-lock:" + b"a" * 32 + b" " + b"b" * 32
        self.result(10, b"CONCURRENCY_TEST_FAILED\nFIXTURE " + fixture + b"\n")
        self.assertEqual(lifecycle("test", -1), 10)
        self.assertEqual(self.marker.call_args_list, [call(-1, True), call(-1, False)])
        self.assertIn("a" * 32, self.output.getvalue())
        self.assertIn("b" * 32, self.output.getvalue())
        self.assertNotIn("untrusted stderr", self.output.getvalue())

    def test_validated_numeric_counts_and_query_plan_are_reported(self):
        self.result(0, b"CONCURRENCY_TEST_PASSED\nCOUNTS 21 300\nPLAN CATALOGUE ALL NONE 600 1\n")
        self.assertEqual(lifecycle("test", -1), 0)
        self.assertIn("MariaDB tests: 21; assertions: 300.", self.output.getvalue())
        self.assertIn("PLAN CATALOGUE ALL NONE 600 1", self.output.getvalue())

    def test_only_fixed_failure_diagnostic_is_reported(self):
        self.result(10, b"CONCURRENCY_TEST_FAILED\nORIGIN PHPUNIT 255\nLINT RACE DUPLICATE_IMPORT 255\nDIAG RACE COMMITTED\n")
        self.assertEqual(lifecycle("test", -1), 10)
        self.assertIn("DIAG RACE COMMITTED", self.output.getvalue())
        self.assertIn("ORIGIN PHPUNIT 255", self.output.getvalue())
        self.assertIn("LINT RACE DUPLICATE_IMPORT 255", self.output.getvalue())

    def test_unsafe_output_cannot_be_reported_as_fixture_or_success(self):
        for status, output in (
            (0, b"CONCURRENCY_TEST_FAILED\n"),
            (0, b"CONCURRENCY_TEST_PASSED\nuntrusted stdout\n"),
            (0, b"CONCURRENCY_TEST_PASSED\nCOUNTS 21 300\nPLAN CATALOGUE ALL secret 600 1\n"),
            (10, b"CONCURRENCY_TEST_FAILED\nFIXTURE untrusted stdout\n"),
            (10, b"CONCURRENCY_TEST_FAILED\nDIAG RACE secret\n"),
            (10, b"CONCURRENCY_TEST_FAILED\nLINT RACE secret 255\n"),
        ):
            with self.subTest(status=status, output=output):
                self.marker.reset_mock()
                self.result(status, output)
                with self.assertRaisesRegex(Refusal, "Unexpected concurrency test response") as error:
                    lifecycle("test", -1)
                self.assertEqual(self.marker.call_args_list, [call(-1, True)])
                self.assertNotIn("untrusted", str(error.exception) + self.output.getvalue())

    def test_runner_watchdog_and_interruption_keep_marker(self):
        for status, output, message in (
            (11, b"CONCURRENCY_TEST_TIMEOUT\n", "exceeded the suite deadline"),
            (12, b"CONCURRENCY_TEST_INTERRUPTED\n", "was interrupted"),
        ):
            with self.subTest(status=status):
                self.marker.reset_mock()
                self.result(status, output)
                with self.assertRaisesRegex(Refusal, message):
                    lifecycle("test", -1)
                self.assertEqual(self.marker.call_args_list, [call(-1, True)])

    def test_host_timeout_keeps_marker(self):
        self.runner.side_effect = subprocess.TimeoutExpired(["docker"], 90, output=b"untrusted stdout")
        with self.assertRaisesRegex(Refusal, "Docker test exceeded its deadline") as error:
            lifecycle("test", -1)
        self.assertEqual(self.marker.call_args_list, [call(-1, True)])
        self.assertNotIn("untrusted", str(error.exception) + self.output.getvalue())

    def test_completed_result_does_not_clear_marker_with_active_runner(self):
        self.result(0, b"CONCURRENCY_TEST_PASSED\n")
        self.project_containers.side_effect = [self.project_containers.return_value, {"runner": ProjectContainer("runner", "running", None)}]
        with self.assertRaisesRegex(Refusal, "A runner is active"):
            lifecycle("test", -1)
        self.assertEqual(self.marker.call_args_list, [call(-1, True)])


class TestSuiteExitPolicy(unittest.TestCase):
    def test_suite_bootstrap_checks_schema_without_booting_laravel(self):
        root = wrapper["ROOT"]
        config = ET.parse(root / "phpunit.concurrency.xml").getroot()
        source = (root / config.attrib["bootstrap"]).read_text(encoding="utf-8")
        _, guard, dispatch = source.partition("if (! defined('CONCURRENCY_LIBRARY_ONLY')) {")
        self.assertTrue(guard, "Missing guarded suite bootstrap")
        # The guarded dispatch is inspected without loading it or opening a database connection.
        self.assertEqual(
            re.findall(r"ConcurrencyEnvironment::(\w+)\(([^()]*)\)", dispatch),
            [("initialize", ""), ("verifySchema", "required: true")],
        )

    def test_skipped_smoke_test_cannot_pass_the_wrapper(self):
        root = wrapper["ROOT"]
        config = ET.parse(root / "phpunit.concurrency.xml")
        for flag in ("failOnSkipped", "failOnIncomplete", "failOnRisky"):
            self.assertEqual(config.getroot().get(flag), "true", flag)

        php = shutil.which("php")
        phpunit = root / "vendor/bin/phpunit"
        if php is None or not phpunit.is_file():
            self.skipTest("Standalone regression requires PHP CLI and installed PHPUnit")

        with TemporaryDirectory() as directory:
            temporary = Path(directory)
            # Keep the real exit policies but point PHPUnit only at a standalone fixture.
            options = config.getroot()
            del options.attrib["bootstrap"]
            options.set("cacheDirectory", str(temporary / "cache"))
            options.remove(options.find("source"))
            options.find("./testsuites/testsuite/directory").text = "."
            config.write(temporary / "phpunit.xml", encoding="utf-8", xml_declaration=True)
            (temporary / "SkippedSmokeTest.php").write_text(
                """<?php
final class SkippedSmokeTest extends PHPUnit\\Framework\\TestCase
{
    public function testSmoke(): void
    {
        self::markTestSkipped('Standalone skip regression');
    }
}
""",
                encoding="utf-8",
            )
            command = [
                php, "-d", "auto_prepend_file=", "-d", "auto_append_file=", str(phpunit),
                "--configuration", "phpunit.xml", "--testsuite", "Concurrency", "--colors=never",
                "--do-not-record-test-run-history",
            ]
            process_options = dict(cwd=temporary, env={}, capture_output=True, check=False, timeout=15)
            result = subprocess.run(command, **process_options)
            control = subprocess.run([*command, "--do-not-fail-on-skipped"], **process_options)

        self.assertTrue(b"Skipped: 1" in result.stdout, "PHPUnit did not report the standalone fixture as skipped")
        self.assertEqual(control.returncode, 0, "A skipped fixture should pass when the skip policy is disabled")
        # Model the runner's exit-code conversion at the Docker boundary.
        status, response = (0, b"CONCURRENCY_TEST_PASSED\n") if result.returncode == 0 else (10, b"CONCURRENCY_TEST_FAILED\n")
        docker = subprocess.CompletedProcess([], status, response, b"")
        run_tests = wrapper["run_tests"]
        with patch.dict(run_tests.__globals__, {"docker_result": Mock(return_value=docker)}):
            self.assertEqual(run_tests([], -1), 10)


class TestDatabaseNetwork(unittest.TestCase):
    def test_database_requires_exclusive_verified_network_before_runner_launch(self):
        container_id = "a" * 64
        network_id = "b" * 64
        network_name = wrapper["NETWORK"]
        container = {
            "Id": container_id,
            "Config": {"Labels": {
                "com.docker.compose.project": wrapper["PROJECT"],
                "com.docker.compose.service": "concurrency-db",
                "com.docker.compose.project.working_dir": str(wrapper["ROOT"]),
                "com.docker.compose.project.config_files": str(wrapper["COMPOSE_FILE"]),
            }},
            "State": {"Status": "running", "Running": True},
        }
        network = {
            "Id": network_id, "Name": network_name, "Internal": True, "Driver": "bridge",
            "Labels": {
                "com.docker.compose.project": wrapper["PROJECT"],
                "com.docker.compose.network": "concurrency",
            },
            "Containers": {container_id: {}},
        }
        replies = {
            "container listing": container_id.encode(),
            "network listing": network_id.encode(),
            "network inspection": json.dumps([network]).encode(),
        }
        expected = {network_name: {"NetworkID": network_id}}
        for case, networks, allowed in (
            ("extra network", {**expected, "car-market_default": {"NetworkID": "c" * 64}}, False),
            ("wrong network ID", {network_name: {"NetworkID": "c" * 64}}, False),
            ("verified network only", expected, True),
        ):
            container["NetworkSettings"] = {"Networks": networks}
            replies["container inspection"] = json.dumps([container]).encode()
            launch = Mock(return_value=0)
            marker = Mock()
            with self.subTest(case=case), patch.dict(lifecycle.__globals__, {
                "os": Mock(fstat=Mock(return_value=Mock(st_size=0))),
                "run": lambda operation, *_: replies[operation],
                "validate_preparation": Mock(),
                "validate_compose": Mock(),
                "run_tests": launch,
                "set_in_flight": marker,
            }), redirect_stdout(StringIO()):
                if allowed:
                    self.assertEqual(lifecycle("test", -1), 0)
                    launch.assert_called_once()
                    self.assertEqual(marker.call_args_list, [call(-1, True), call(-1, False)])
                else:
                    with self.assertRaisesRegex(Refusal, "attached only to the verified concurrency network"):
                        lifecycle("test", -1)
                    launch.assert_not_called()
                    marker.assert_not_called()
