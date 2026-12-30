"""Compatibility entry point for the canonical GitHub governance test suite.

Run the same tests as CI, without duplicating their implementation.
"""

import importlib.util
import pathlib
import sys
import unittest


def load_tests(loader, tests, pattern):
    path = pathlib.Path(__file__).resolve().parents[1] / ".github" / "tests" / "test_governanca_promocoes.py"
    spec = importlib.util.spec_from_file_location("veredas_governance_test_suite", path)
    if spec is None or spec.loader is None:
        raise RuntimeError(f"Cannot load canonical governance tests: {path}")
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module
    spec.loader.exec_module(module)
    return loader.loadTestsFromModule(module)


if __name__ == "__main__":
    unittest.main()
