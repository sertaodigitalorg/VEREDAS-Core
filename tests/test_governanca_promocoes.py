import contextlib
import io
import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest import mock


ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = ROOT / ".github" / "workflows" / "governanca-promocoes.yml"
HEAD_SHA = "a" * 40
PUBLICATION_FIELD = "Publica\u00e7\u00e3o"


def load_linked_issues_script():
    lines = WORKFLOW.read_text(encoding="utf-8").splitlines()
    end_index = next(
        index
        for index, line in enumerate(lines)
        if line.strip()
        == 'print("Refer\u00eancias a issues do VEREDAS verificadas.")'
    )
    run_index = max(
        index
        for index in range(end_index)
        if lines[index].strip() == "run: |"
    )
    block = lines[run_index + 1 : end_index + 1]
    if block[0].strip() != "python3 - <<'PY'":
        raise AssertionError("The linked-issues step is not an inline Python script.")

    script_lines = []
    for line in block[1:]:
        if line:
            if not line.startswith("          "):
                raise AssertionError("Unexpected indentation in the inline script.")
            line = line[10:]
        script_lines.append(line)
    return "\n".join(script_lines)


class PromotionIssueValidationTests(unittest.TestCase):
    def run_validator(self, publication_issue, prior_issue, prior_sha):
        event = {
            "pull_request": {
                "base": {"ref": "main"},
                "head": {"sha": HEAD_SHA},
                "body": (
                    f"{PUBLICATION_FIELD}: "
                    f"sertaodigitalorg/VEREDAS#{publication_issue}"
                ),
            }
        }
        associated_pulls = [
            {
                "base": {
                    "ref": "integration",
                    "repo": {"full_name": "sertaodigitalorg/VEREDAS-Core"},
                },
                "head": {
                    "ref": "community",
                    "repo": {"full_name": "sertaodigitalorg/VEREDAS-Core"},
                },
                "merged_at": "2026-01-01T00:00:00Z",
                "merge_commit_sha": prior_sha,
                "body": (
                    f"{PUBLICATION_FIELD}: "
                    f"sertaodigitalorg/VEREDAS#{prior_issue}"
                ),
            }
        ]
        script = load_linked_issues_script()
        compile(script, str(WORKFLOW), "exec")

        with tempfile.TemporaryDirectory() as directory:
            event_path = Path(directory) / "event.json"
            event_path.write_text(json.dumps(event), encoding="utf-8")

            def fake_urlopen(request, timeout=10):
                url = request.full_url
                if "/issues/" in url:
                    payload = {"title": f"{PUBLICATION_FIELD}: teste"}
                elif "/commits/" in url and "/pulls?" in url:
                    payload = associated_pulls
                else:
                    raise AssertionError(f"Unexpected API URL: {url}")

                class Response:
                    def __enter__(self):
                        return self

                    def __exit__(self, *args):
                        return False

                    def read(self):
                        return json.dumps(payload).encode("utf-8")

                return Response()

            output = io.StringIO()
            with mock.patch.dict(
                os.environ,
                {
                    "GITHUB_EVENT_PATH": str(event_path),
                    "GITHUB_TOKEN": "test-token",
                },
            ):
                with mock.patch(
                    "urllib.request.urlopen", side_effect=fake_urlopen
                ):
                    with contextlib.redirect_stdout(output):
                        exec(
                            compile(script, str(WORKFLOW), "exec"),
                            {"__name__": "__main__"},
                        )
            return output.getvalue()

    def test_accepts_same_publication_issue(self):
        output = self.run_validator(901001, 901001, HEAD_SHA)
        self.assertIn("verificadas", output)

    def test_rejects_different_publication_issue(self):
        with self.assertRaisesRegex(SystemExit, "deve ser igual"):
            self.run_validator(901002, 901001, HEAD_SHA)

    def test_rejects_missing_matching_integration_promotion(self):
        with self.assertRaises(SystemExit):
            self.run_validator(901001, 901001, "different-merge-sha")


if __name__ == "__main__":
    unittest.main()
