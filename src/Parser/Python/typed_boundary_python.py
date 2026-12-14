"""Collect explicit broad internal annotation candidates without executing source."""

import ast
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parent))

BARE = {"dict", "list", "set", "frozenset", "tuple", "object", "typing.Any",
        "typing.Dict", "typing.List", "typing.Set", "typing.FrozenSet", "typing.Tuple",
        "typing.Mapping", "typing.MutableMapping", "typing.Sequence", "typing.Iterable",
        "collections.abc.Mapping", "collections.abc.MutableMapping",
        "collections.abc.Sequence", "collections.abc.Iterable"}
CONTAINERS = BARE - {"object", "typing.Any"}


def imported_names(tree: ast.Module) -> dict[str, str]:
    names: dict[str, str] = {}
    for node in tree.body:
        if isinstance(node, ast.Import):
            for alias in node.names:
                if alias.name in ("typing", "collections.abc", "typing_extensions"):
                    names[alias.asname or alias.name.split(".")[0]] = (
                        alias.name if alias.asname else alias.name.split(".")[0]
                    )
        elif isinstance(node, ast.ImportFrom) and node.level == 0:
            if node.module in ("typing", "collections.abc", "typing_extensions"):
                for alias in node.names:
                    names[alias.asname or alias.name] = f"{node.module}.{alias.name}"
    return names


def qualified(node: ast.expr, names: dict[str, str]) -> str:
    if isinstance(node, ast.Name):
        return names.get(node.id, node.id)
    if isinstance(node, ast.Attribute):
        return qualified(node.value, names) + "." + node.attr
    return ""


def broad(node: ast.expr, names: dict[str, str]) -> bool:
    if isinstance(node, ast.Constant) and isinstance(node.value, str):
        try:
            return broad(ast.parse(node.value, mode="eval").body, names)
        except SyntaxError:
            return False
    name = qualified(node, names).replace("typing_extensions.", "typing.")
    if name in BARE:
        return True
    if isinstance(node, ast.BinOp) and isinstance(node.op, ast.BitOr):
        return broad(node.left, names) or broad(node.right, names)
    if isinstance(node, ast.Subscript):
        owner = qualified(node.value, names).replace("typing_extensions.", "typing.")
        args = node.slice.elts if isinstance(node.slice, ast.Tuple) else [node.slice]
        if owner == "typing.Annotated":
            return broad(args[0], names) if args else False
        if owner in CONTAINERS or owner in {"typing.Optional", "typing.Union"}:
            return any(broad(arg, names) for arg in args)
    return False


def signatures(body: list[ast.stmt], prefix: str = ""):
    for node in body:
        if isinstance(node, ast.ClassDef):
            yield from signatures(node.body, prefix + node.name + ".")
        elif isinstance(node, (ast.FunctionDef, ast.AsyncFunctionDef)):
            if not node.name.startswith("__"):
                yield prefix + node.name, node
        elif isinstance(node, (ast.If, ast.For, ast.AsyncFor, ast.While, ast.With, ast.AsyncWith)):
            yield from signatures(node.body, prefix)
            yield from signatures(getattr(node, "orelse", []), prefix)
        elif isinstance(node, (ast.Try, ast.TryStar)):
            yield from signatures(node.body, prefix)
            yield from signatures(node.orelse, prefix)
            yield from signatures(node.finalbody, prefix)
            for handler in node.handlers:
                yield from signatures(handler.body, prefix)
        elif isinstance(node, ast.Match):
            for case in node.cases:
                yield from signatures(case.body, prefix)


def scan(target: Path, paths: list[str]) -> dict:
    files = [target / path for path in paths]
    total = 0
    candidates: list[str] = []
    for path in files:
        relative = path.relative_to(target).as_posix()
        try:
            if path.is_symlink() or path.resolve(strict=True) != path or not path.is_file():
                raise ValueError("Aliased or nonregular internal source: " + relative)
            with path.open("rb") as stream:
                data = stream.read(4_194_305)
            total += len(data)
            if len(data) > 4_194_304 or total > 33_554_432:
                raise ValueError("Internal source exceeds evidence budget.")
            tree = ast.parse(data, filename=relative)
        except (OSError, SyntaxError, ValueError, UnicodeError) as error:
            raise ValueError(f"Cannot parse {relative}: {type(error).__name__}") from error
        names = imported_names(tree)
        for label, node in signatures(tree.body):
            args = node.args
            parameters = [*args.posonlyargs, *args.args, *args.kwonlyargs]
            if args.vararg:
                parameters.append(args.vararg)
            if args.kwarg:
                parameters.append(args.kwarg)
            for parameter in parameters:
                if parameter.annotation is not None and broad(parameter.annotation, names):
                    candidates.append(f"{relative}:{parameter.lineno} {label} parameter {parameter.arg} has a broad dynamic annotation.")
            if node.returns is not None and broad(node.returns, names):
                candidates.append(f"{relative}:{node.lineno} {label} return has a broad dynamic annotation.")
            if len(candidates) > 1000:
                raise ValueError("Python boundary candidate limit exceeded; review declared source scope.")
    return {"files": len(files), "candidates": candidates}


def main() -> None:
    try:
        result = scan(Path(sys.argv[1]).resolve(strict=True), json.load(sys.stdin))
    except (OSError, ValueError, RecursionError) as error:
        result = {"error": str(error)}
    print(json.dumps(result, ensure_ascii=True))


if __name__ == "__main__":
    main()
