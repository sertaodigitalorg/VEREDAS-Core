#!/usr/bin/env python3
"""Validate the local governance documentation and its qualification examples."""

from __future__ import annotations

import argparse
import re
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
POLICY_URL = "https://github.com/sertaodigitalorg/VEREDAS/issues/83"
CANONICAL_PATH = (
    "sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md"
)
TEMPORARY_BRANCH_URL = "/blob/chore/issue-83-governanca-dod-gate-local/"
REFERENCE = r"sertaodigitalorg/VEREDAS#[1-9][0-9]*"
DOCUMENTS = (
    "AGENTS.md",
    "CONTRIBUTING.md",
    ".github/ISSUE_TEMPLATE/desenvolvimento.md",
    ".github/pull_request_template.md",
    ".github/copilot-instructions.md",
    "docs/governanca-contribuicoes.md",
)
REQUIRED_TERMS = (
    "testes unitários",
    "funcionais",
    "positivos",
    "negativos",
    "falha",
    "skip",
    "SHA",
    "N/A",
    "PENDING_SYNC",
)


def remove_comments(body: str) -> str:
    return re.sub(r"<!--.*?-->", "", body, flags=re.DOTALL)


def valid_qualification(body: str, base: str) -> bool:
    body = remove_comments(body)
    field = "Issues" if base == "community" else "Publicação"
    values = re.findall(
        rf"^[ \t]*{field}[ \t]*:[ \t]*([^\r\n]*)", body, re.MULTILINE
    )
    pattern = (
        rf"{REFERENCE}(?:[ \t]*,[ \t]*{REFERENCE})*"
        if base == "community"
        else REFERENCE
    )
    return len(values) == 1 and re.fullmatch(pattern, values[0].strip()) is not None


def validate_documents(root: Path = ROOT) -> list[str]:
    errors: list[str] = []
    for relative in DOCUMENTS:
        path = root / relative
        if not path.is_file():
            errors.append(f"{relative}: arquivo ausente")
            continue
        text = path.read_text(encoding="utf-8")
        if POLICY_URL not in text:
            errors.append(f"{relative}: falta o link estável da VEREDAS#83")
        if CANONICAL_PATH not in text:
            errors.append(f"{relative}: falta o caminho canônico da política")
        if TEMPORARY_BRANCH_URL in text:
            errors.append(f"{relative}: contém link temporário da branch")
        for term in REQUIRED_TERMS:
            if term.casefold() not in text.casefold():
                errors.append(f"{relative}: falta o requisito '{term}'")
    return errors


def self_test() -> list[str]:
    cases = (
        (
            "community aceita uma issue",
            "community",
            "Issues: sertaodigitalorg/VEREDAS#83",
            True,
        ),
        (
            "community aceita múltiplas issues",
            "community",
            "Issues: sertaodigitalorg/VEREDAS#12, sertaodigitalorg/VEREDAS#83",
            True,
        ),
        (
            "community rejeita campo vazio",
            "community",
            "Issues:",
            False,
        ),
        (
            "community rejeita repositório incorreto",
            "community",
            "Issues: outra/VEREDAS#83",
            False,
        ),
        (
            "community rejeita campo duplicado",
            "community",
            "Issues: sertaodigitalorg/VEREDAS#12\nIssues: sertaodigitalorg/VEREDAS#83",
            False,
        ),
        (
            "promoção aceita uma referência",
            "integration",
            "Publicação: sertaodigitalorg/VEREDAS#83",
            True,
        ),
        (
            "promoção rejeita múltiplas referências",
            "main",
            "Publicação: sertaodigitalorg/VEREDAS#12, sertaodigitalorg/VEREDAS#83",
            False,
        ),
        (
            "comentários são ignorados",
            "community",
            "<!-- Issues: inválido -->\nIssues: sertaodigitalorg/VEREDAS#83",
            True,
        ),
    )
    failures = [
        name
        for name, base, body, expected in cases
        if valid_qualification(body, base) != expected
    ]
    if failures:
        return ["casos falhos: " + ", ".join(failures)]
    return []


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument(
        "--self-test",
        action="store_true",
        help="executa também casos positivos e negativos de qualificação",
    )
    args = parser.parse_args()

    errors = validate_documents()
    if args.self_test:
        errors.extend(self_test())
    if errors:
        for error in errors:
            print(f"ERRO: {error}")
        return 1

    suffix = " e casos positivos/negativos" if args.self_test else ""
    print(f"Documentação de governança{suffix} válida.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
