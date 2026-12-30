import contextlib
import io
import json
import os
import runpy
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / ".github" / "scripts" / "governanca_promocoes.py"
REPOSITORY = "sertaodigitalorg/VEREDAS-Core"
HEAD_SHA = "a" * 40
PUBLICATION_FIELD = "Publica\u00e7\u00e3o"


class PromotionIssueValidationTests(unittest.TestCase):
    def run_validator(self, publication_issue, prior_issue, prior_sha):
        pull = {
            "number": 1,
            "base": {"ref": "main", "repo": {"full_name": REPOSITORY}},
            "head": {"sha": HEAD_SHA, "ref": "integration", "repo": {"full_name": REPOSITORY}},
            "body": f"{PUBLICATION_FIELD}: sertaodigitalorg/VEREDAS#{publication_issue}",
        }
        event = {
            "action": "synchronize",
            "repository": {"full_name": REPOSITORY},
            "pull_request": pull,
        }
        associated_pulls = [
            {
                "number": 2,
                "base": {"ref": "integration", "repo": {"full_name": REPOSITORY}},
                "head": {"ref": "community", "repo": {"full_name": REPOSITORY}},
                "merged_at": "2026-01-01T00:00:00Z",
                "merge_commit_sha": prior_sha,
                "body": f"{PUBLICATION_FIELD}: sertaodigitalorg/VEREDAS#{prior_issue}",
            }
        ]
        with tempfile.TemporaryDirectory() as directory:
            event_path = Path(directory) / "event.json"
            event_path.write_text(json.dumps(event), encoding="utf-8")

            def fake_urlopen(request, timeout=15):
                url = request.full_url
                if url.startswith(f"https://api.github.com/repos/{REPOSITORY}/pulls?"):
                    payload = [pull]
                elif url.startswith("https://api.github.com/repos/sertaodigitalorg/VEREDAS/issues/"):
                    payload = {"title": f"{PUBLICATION_FIELD}: teste"}
                elif url.startswith(f"https://api.github.com/repos/{REPOSITORY}/commits/{HEAD_SHA}/pulls?"):
                    payload = associated_pulls
                else:
                    raise AssertionError(f"Unexpected API URL: {url}")

                return io.BytesIO(json.dumps(payload).encode("utf-8"))

            output = io.StringIO()
            with mock.patch.dict(
                os.environ,
                {
                    "GITHUB_EVENT_PATH": str(event_path),
                    "GITHUB_REPOSITORY": REPOSITORY,
                    "GITHUB_TOKEN": "test-token",
                },
                clear=True,
            ), mock.patch(
                "urllib.request.urlopen", side_effect=fake_urlopen
            ), mock.patch.object(
                sys, "argv", [str(SCRIPT), "--check", "linked-issues"]
            ), contextlib.redirect_stdout(output):
                with self.assertRaises(SystemExit) as raised:
                    runpy.run_path(str(SCRIPT), run_name="__main__")
            return raised.exception.code, output.getvalue()

    def test_accepts_same_publication_issue(self):
        status, output = self.run_validator(901001, 901001, HEAD_SHA)
        self.assertEqual(0, status, output)
        self.assertIn("Referencias verificadas", output)

    def test_rejects_different_publication_issue(self):
        status, output = self.run_validator(901002, 901001, HEAD_SHA)
        self.assertEqual(1, status, output)
        self.assertIn("deve ser igual", output)

    def test_rejects_missing_matching_integration_promotion(self):
        status, output = self.run_validator(901001, 901001, "different-merge-sha")
        self.assertEqual(1, status, output)
        self.assertIn("nao corresponde a uma unica PR", output)


if __name__ == "__main__":
    unittest.main()
