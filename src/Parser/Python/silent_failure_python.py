"""Extract Canon011 Python exception-handler evidence without executing target code."""

import ast
import json
from pathlib import Path
import sys

def inert_statement(node: ast.stmt) -> bool:
    return isinstance(node, ast.Pass) or (
        isinstance(node, ast.Expr)
        and isinstance(node.value, ast.Constant)
        and (isinstance(node.value.value, str) or node.value.value is Ellipsis)
    )


def empty_return(node: ast.stmt) -> bool:
    if not isinstance(node, ast.Return):
        return False
    value = node.value
    return (
        value is None
        or (isinstance(value, ast.Constant) and (value.value is None or value.value is False))
        or (isinstance(value, (ast.List, ast.Tuple)) and not value.elts)
        or (isinstance(value, ast.Dict) and not value.keys)
    )


def scan(target: Path, paths: list[str]) -> dict:
    files = [target / path for path in paths]
    total = 0
    hard: list[str] = []
    semantic: list[str] = []
    for path in files:
        relative = path.relative_to(target).as_posix()
        try:
            if path.is_symlink() or path.resolve(strict=True) != path or not path.is_file():
                raise ValueError("Aliased or nonregular source: " + relative)
            with path.open("rb") as stream:
                data = stream.read(4_194_305)
            total += len(data)
            if len(data) > 4_194_304 or total > 33_554_432:
                raise ValueError("Source exceeds evidence budget.")
            tree = ast.parse(data, filename=relative)
        except (OSError, SyntaxError, ValueError, UnicodeError) as error:
            raise ValueError(f"Cannot parse {relative}: {type(error).__name__}") from error
        for node in ast.walk(tree):
            if not isinstance(node, ast.ExceptHandler):
                continue
            active = [statement for statement in node.body if not inert_statement(statement)]
            if not active:
                hard.append(f"{relative}:{node.lineno} contains an inert Python exception handler.")
            elif len(active) == 1 and empty_return(active[0]):
                semantic.append(f"{relative}:{node.lineno} returns an empty success-like value from a Python exception handler.")
            if len(hard) + len(semantic) > 1000:
                raise ValueError("Python candidate evidence limit exceeded; review the declared source scope.")
    return {"files": len(files), "hard": hard, "semantic": semantic}


def main() -> None:
    try:
        result = scan(Path(sys.argv[1]).resolve(strict=True), json.load(sys.stdin))
    except (OSError, ValueError, RecursionError) as error:
        result = {"error": str(error)}
    print(json.dumps(result, ensure_ascii=True))


if __name__ == "__main__":
    main()
