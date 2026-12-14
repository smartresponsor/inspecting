"""Collect tooling class candidates without executing source."""
import ast
import json
from pathlib import Path
import sys


def scan(target: Path, paths: list[str]) -> dict:
    semantic = []
    total = 0
    for relative in paths:
        path = target / relative
        if path.is_symlink() or path.resolve(strict=True) != path or not path.is_file():
            raise ValueError("Aliased or nonregular tooling source: " + relative)
        with path.open("rb") as stream:
            data = stream.read(4_194_305)
        total += len(data)
        if len(data) > 4_194_304 or total > 33_554_432:
            raise ValueError("Tooling source exceeds evidence budget.")
        try:
            tree = ast.parse(data, filename=relative)
        except (SyntaxError, ValueError, UnicodeError) as error:
            raise ValueError(f"Cannot parse {relative}: {type(error).__name__}") from error
        for node in tree.body:
            if isinstance(node, ast.ClassDef):
                semantic.append(f"{relative}:{node.lineno} declares reusable tooling type candidate {node.name}.")
        if len(semantic) > 1000:
            raise ValueError("Tooling candidate limit exceeded.")
    return {"files": len(paths), "semantic": semantic}


if __name__ == "__main__":
    try:
        result = scan(Path(sys.argv[1]).resolve(strict=True), json.load(sys.stdin))
    except (OSError, ValueError, RecursionError) as error:
        result = {"error": str(error)}
    print(json.dumps(result, ensure_ascii=True))
