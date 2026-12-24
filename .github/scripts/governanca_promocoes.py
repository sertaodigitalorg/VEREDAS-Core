#!/usr/bin/env python3
"""Valida a governanca de PRs sem executar codigo da branch contribuinte."""

from __future__ import annotations

import argparse
import json
import os
import re
from dataclasses import dataclass
from typing import Any, Iterable
from urllib.error import HTTPError, URLError
from urllib.parse import quote
from urllib.request import Request, urlopen

API_ROOT = "https://api.github.com"
CENTRAL_REPOSITORY = "sertaodigitalorg/VEREDAS"
SUPPORTED_REPOSITORIES = {
    CENTRAL_REPOSITORY,
    "sertaodigitalorg/VEREDAS-Core",
    "sertaodigitalorg/VEREDAS-PWA",
    "sertaodigitalorg/VEREDAS-Edge",
}
PROTECTED_BASES = {"community", "integration", "main"}
EXPECTED_PROMOTION_SOURCE = {"integration": "community", "main": "integration"}
TEAM_SLUG = "guardioes-digitais-do-veredas"


class GovernanceError(RuntimeError):
    """Erro de politica que deve reprovar o status check."""


@dataclass(frozen=True)
class Context:
    repository: str
    head_sha: str
    action: str
    pull_number: int
    github_token: str
    team_token: str | None


def api_json(url: str, token: str, purpose: str) -> Any:
    request = Request(url, headers={
        "Accept": "application/vnd.github+json",
        "Authorization": f"Bearer {token}",
        "X-GitHub-Api-Version": "2022-11-28",
    })
    try:
        with urlopen(request, timeout=15) as response:
            return json.load(response)
    except HTTPError as error:
        raise GovernanceError(f"{purpose} (HTTP {error.code}).") from None
    except (URLError, TimeoutError, json.JSONDecodeError):
        raise GovernanceError(f"{purpose}.") from None


def paginated_api(url: str, token: str, purpose: str) -> Iterable[dict[str, Any]]:
    page = 1
    while True:
        separator = "&" if "?" in url else "?"
        result = api_json(f"{url}{separator}per_page=100&page={page}", token, purpose)
        if not isinstance(result, list):
            raise GovernanceError(f"{purpose}: resposta inesperada da API.")
        yield from result
        if len(result) < 100:
            return
        page += 1


def load_context() -> Context:
    try:
        with open(os.environ["GITHUB_EVENT_PATH"], encoding="utf-8") as event_file:
            event = json.load(event_file)
        pull = event["pull_request"]
        repository = os.environ["GITHUB_REPOSITORY"]
        github_token = os.environ["GITHUB_TOKEN"]
    except (KeyError, OSError, json.JSONDecodeError) as error:
        raise GovernanceError("Evento ou ambiente do GitHub Actions invalido.") from error

    if (
        repository not in SUPPORTED_REPOSITORIES
        or (event.get("repository") or {}).get("full_name") != repository
    ):
        raise GovernanceError("Repositorio do evento nao autorizado para este workflow.")
    return Context(
        repository=repository,
        head_sha=pull["head"]["sha"],
        action=event.get("action", ""),
        pull_number=int(pull["number"]),
        github_token=github_token,
        team_token=os.environ.get("VEREDAS_TEAM_READ_TOKEN"),
    )


def open_pulls_for_sha(context: Context) -> list[dict[str, Any]]:
    pulls = paginated_api(
        f"{API_ROOT}/repos/{context.repository}/pulls?state=open",
        context.github_token,
        "Nao foi possivel listar os Pull Requests abertos",
    )
    matches = [
        pull for pull in pulls
        if pull.get("head", {}).get("sha") == context.head_sha
        and pull.get("base", {}).get("ref") in PROTECTED_BASES
        and (pull.get("base", {}).get("repo") or {}).get("full_name") == context.repository
    ]
    if context.action != "closed" and not any(
        int(pull.get("number", 0)) == context.pull_number for pull in matches
    ):
        raise GovernanceError(
            "O Pull Request do evento nao apareceu na consulta agregada; tente novamente."
        )
    return matches


def reference_numbers(pull: dict[str, Any], repository: str) -> list[str]:
    branch = pull["base"]["ref"]
    body = re.sub(r"<!--.*?-->", "", pull.get("body") or "", flags=re.DOTALL)
    field = "Issues" if branch == "community" else "Publicação"
    values = re.findall(
        rf"^[ \t]*{field}[ \t]*:[ \t]*([^\r\n]*)", body, re.MULTILINE
    )
    if repository == CENTRAL_REPOSITORY:
        reference = r"#[1-9][0-9]*"
        example = "Issues: #12, #34" if branch == "community" else "Publicação: #56"
    else:
        reference = r"sertaodigitalorg/VEREDAS#[1-9][0-9]*"
        example = (
            "Issues: sertaodigitalorg/VEREDAS#12, sertaodigitalorg/VEREDAS#34"
            if branch == "community"
            else "Publicação: sertaodigitalorg/VEREDAS#56"
        )
    pattern = reference if branch != "community" else rf"{reference}(?:[ \t]*,[ \t]*{reference})*"
    if len(values) != 1 or not re.fullmatch(pattern, values[0].strip()):
        raise GovernanceError(
            f"PR #{pull['number']}: informe uma linha no formato {example}, com os numeros reais."
        )
    return re.findall(r"#([0-9]+)", values[0])


def validate_central_issues(numbers: Iterable[str], token: str, branch: str) -> None:
    for number in dict.fromkeys(numbers):
        issue = api_json(
            f"{API_ROOT}/repos/{CENTRAL_REPOSITORY}/issues/{number}", token,
            f"Falha ao consultar a issue #{number}",
        )
        if "pull_request" in issue:
            raise GovernanceError(f"#{number} e um PR. Informe a issue correspondente.")
        if branch != "community" and not issue.get("title", "").startswith("Publicação:"):
            raise GovernanceError(
                f"A issue #{number} precisa ter um titulo iniciado por Publicação:."
            )


def publication_number(pull: dict[str, Any], repository: str) -> str:
    numbers = reference_numbers(pull, repository)
    if len(numbers) != 1:
        raise GovernanceError(
            f"PR #{pull['number']}: uma promocao deve referenciar uma unica issue de publicacao."
        )
    return numbers[0]


def validate_publication_continuity(
    pull: dict[str, Any], repository: str, token: str, expected_number: str
) -> None:
    head_sha = pull["head"]["sha"]
    associated = list(paginated_api(
        f"{API_ROOT}/repos/{repository}/commits/{quote(head_sha, safe='')}/pulls",
        token, "Nao foi possivel consultar a promocao community -> integration",
    ))
    promotions = [
        candidate for candidate in associated
        if candidate.get("base", {}).get("ref") == "integration"
        and (candidate.get("base", {}).get("repo") or {}).get("full_name") == repository
        and candidate.get("head", {}).get("ref") == "community"
        and (candidate.get("head", {}).get("repo") or {}).get("full_name") == repository
        and candidate.get("merged_at")
        and candidate.get("merge_commit_sha") == head_sha
    ]
    if len(promotions) != 1:
        raise GovernanceError(
            "O commit de integration nao corresponde a uma unica PR community -> integration mesclada."
        )
    if publication_number(promotions[0], repository) != expected_number:
        raise GovernanceError(
            "A referencia Publicação deve ser igual a usada na promocao community -> integration."
        )


def validate_linked_issues(pulls: Iterable[dict[str, Any]], context: Context) -> None:
    checked = 0
    for pull in pulls:
        branch = pull["base"]["ref"]
        numbers = reference_numbers(pull, context.repository)
        validate_central_issues(numbers, context.github_token, branch)
        if branch == "main":
            validate_publication_continuity(
                pull, context.repository, context.github_token, numbers[0]
            )
        checked += 1
    print(f"Referencias verificadas em {checked} PR(s) aberto(s) com o mesmo SHA.")


def validate_membership(author: str, token: str) -> None:
    membership = api_json(
        f"{API_ROOT}/orgs/sertaodigitalorg/teams/{TEAM_SLUG}/memberships/"
        f"{quote(author, safe='')}", token,
        f"Falha ao consultar o vinculo de {author} com os Guardioes",
    )
    if membership.get("state") != "active":
        raise GovernanceError(f"{author} precisa ser membro ativo dos Guardioes.")


def validate_promotions(pulls: Iterable[dict[str, Any]], context: Context) -> None:
    promotions = [pull for pull in pulls if pull["base"]["ref"] != "community"]
    if promotions and not context.team_token:
        raise GovernanceError("A credencial de leitura do time ainda nao foi configurada.")
    checked_authors: set[str] = set()
    for pull in promotions:
        base, head = pull["base"], pull["head"]
        if (
            (head.get("repo") or {}).get("full_name") != context.repository
            or head.get("ref") != EXPECTED_PROMOTION_SOURCE.get(base.get("ref"))
        ):
            raise GovernanceError(f"PR #{pull['number']}: origem invalida para a promocao.")
        author = pull["user"]["login"]
        if author not in checked_authors:
            validate_membership(author, context.team_token or "")
            checked_authors.add(author)
    print(f"Origem e autoria verificadas em {len(promotions)} promocao(oes) com o mesmo SHA.")


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", required=True, choices=("linked-issues", "promotion-policy"))
    args = parser.parse_args()
    try:
        context = load_context()
        pulls = open_pulls_for_sha(context)
        if args.check == "linked-issues":
            validate_linked_issues(pulls, context)
        else:
            validate_promotions(pulls, context)
    except GovernanceError as error:
        print(str(error))
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
