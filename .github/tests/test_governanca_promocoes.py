import importlib.util
import pathlib
import sys
import unittest
from unittest.mock import patch

SCRIPT = pathlib.Path(__file__).parents[1] / "scripts" / "governanca_promocoes.py"
SPEC = importlib.util.spec_from_file_location("governanca_promocoes", SCRIPT)
governance = importlib.util.module_from_spec(SPEC)
assert SPEC.loader
sys.modules[SPEC.name] = governance
SPEC.loader.exec_module(governance)


def pull(number, base, head="feature/teste", body="", sha="abc123", author="tester"):
    repository = "sertaodigitalorg/VEREDAS"
    return {
        "number": number, "body": body, "user": {"login": author},
        "base": {"ref": base, "repo": {"full_name": repository}},
        "head": {"ref": head, "sha": sha, "repo": {"full_name": repository}},
    }


class GovernanceTests(unittest.TestCase):
    def context(self, repository="sertaodigitalorg/VEREDAS"):
        return governance.Context(repository, "abc123", "opened", 1, "token", "team-token")

    def test_rejects_missing_issue_in_any_pr_with_same_sha(self):
        pulls = [pull(1, "community", body="Issues: #45"), pull(2, "community")]
        with patch.object(governance, "validate_central_issues"):
            with self.assertRaisesRegex(governance.GovernanceError, "PR #2"):
                governance.validate_linked_issues(pulls, self.context())

    def test_accepts_component_reference(self):
        item = pull(1, "community", body="Issues: sertaodigitalorg/VEREDAS#45")
        with patch.object(governance, "validate_central_issues") as validate:
            governance.validate_linked_issues(
                [item], self.context("sertaodigitalorg/VEREDAS-Core")
            )
        validate.assert_called_once_with(["45"], "token", "community")

    def test_rejects_wrong_promotion_origin(self):
        with self.assertRaisesRegex(governance.GovernanceError, "origem invalida"):
            governance.validate_promotions([pull(1, "integration")], self.context())

    def test_validates_author_membership_for_promotion(self):
        item = pull(1, "integration", head="community", author="guardiao")
        with patch.object(governance, "validate_membership") as membership:
            governance.validate_promotions([item], self.context())
        membership.assert_called_once_with("guardiao", "team-token")

    def test_rejects_inactive_team_member(self):
        with patch.object(governance, "api_json", return_value={"state": "pending"}):
            with self.assertRaisesRegex(governance.GovernanceError, "membro ativo"):
                governance.validate_membership("tester", "token")

    def test_rejects_different_publication_between_promotions(self):
        target = pull(8, "main", head="integration", body="Publicação: #47")
        previous = pull(7, "integration", head="community", body="Publicação: #59")
        previous.update({"merged_at": "2026-12-13T00:00:00Z", "merge_commit_sha": "abc123"})
        with patch.object(governance, "paginated_api", return_value=iter([previous])):
            with self.assertRaisesRegex(governance.GovernanceError, "deve ser igual"):
                governance.validate_publication_continuity(target, self.context().repository, "token", "47")

    def test_accepts_same_publication_between_promotions(self):
        target = pull(8, "main", head="integration", body="Publicação: #47")
        previous = pull(7, "integration", head="community", body="Publicação: #47")
        previous.update({"merged_at": "2026-12-13T00:00:00Z", "merge_commit_sha": "abc123"})
        with patch.object(governance, "paginated_api", return_value=iter([previous])):
            governance.validate_publication_continuity(target, self.context().repository, "token", "47")

    def test_api_failure_is_fail_closed(self):
        with patch.object(governance, "urlopen", side_effect=governance.URLError("offline")):
            with self.assertRaisesRegex(governance.GovernanceError, "Nao foi possivel"):
                governance.api_json("https://example.invalid", "token", "Nao foi possivel consultar")


if __name__ == "__main__":
    unittest.main()
