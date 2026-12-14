"use strict";
const {ts, parseSources} = require("./parser_source.cjs");

function broad(node) {
    if (!node) return false;
    if ([ts.SyntaxKind.AnyKeyword, ts.SyntaxKind.UnknownKeyword, ts.SyntaxKind.ObjectKeyword,
         ts.SyntaxKind.JSDocAllType, ts.SyntaxKind.JSDocUnknownType].includes(node.kind)) return true;
    if (ts.isUnionTypeNode(node) || ts.isIntersectionTypeNode(node)) return node.types.some(broad);
    if (ts.isArrayTypeNode(node)) return broad(node.elementType);
    if (ts.isTupleTypeNode(node)) return node.elements.some(broad);
    if (ts.isParenthesizedTypeNode(node) || ts.isJSDocNullableType(node) ||
        ts.isJSDocNonNullableType(node) || ts.isJSDocOptionalType(node) ||
        ts.isJSDocVariadicType(node)) return broad(node.type);
    if (ts.isTypeReferenceNode(node) && ts.isIdentifier(node.typeName)) {
        const name = node.typeName.text;
        if (["Object", "object", "any", "unknown"].includes(name)) return true;
        if (["Array", "ReadonlyArray", "Record", "Map", "ReadonlyMap", "Set", "ReadonlySet", "Promise", "Iterable"].includes(name)) {
            return !node.typeArguments?.length || node.typeArguments.some(broad);
        }
    }
    if (ts.isTypeLiteralNode(node)) {
        return node.members.some(member => ts.isIndexSignatureDeclaration(member) && broad(member.type));
    }
    return false;
}

parseSources(["js", "jsx", "mjs", "cjs"], (source, location, hard, semantic) => {
    function signature(node) {
        if (node.modifiers?.some(mod => mod.kind === ts.SyntaxKind.PrivateKeyword) ||
            (node.name && ts.isPrivateIdentifier(node.name))) return;
        for (const param of node.parameters || []) {
            if (broad(ts.getJSDocType(param))) {
                semantic.push(location(param) + " broad explicit parameter type requires internal contract review.");
            }
        }
        if (broad(ts.getJSDocReturnType(node))) {
            semantic.push(location(node) + " broad explicit return type requires internal contract review.");
        }
    }
    for (const statement of source.statements) {
        if (ts.isFunctionDeclaration(statement)) signature(statement);
        if (ts.isVariableStatement(statement)) {
            for (const decl of statement.declarationList.declarations) {
                if (decl.initializer && (ts.isArrowFunction(decl.initializer) || ts.isFunctionExpression(decl.initializer))) {
                    signature(decl.initializer);
                }
            }
        }
        if (ts.isClassDeclaration(statement) || ts.isInterfaceDeclaration(statement)) {
            for (const member of statement.members) {
                if (ts.isMethodDeclaration(member) || ts.isMethodSignature(member) ||
                    ts.isConstructorDeclaration(member) || ts.isGetAccessorDeclaration(member) ||
                    ts.isSetAccessorDeclaration(member)) signature(member);
            }
        }
    }
});
