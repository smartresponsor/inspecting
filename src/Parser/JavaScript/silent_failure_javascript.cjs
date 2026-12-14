"use strict";
const {ts, parseSources} = require("./parser_source.cjs");

function inert(statement) {
    return ts.isEmptyStatement(statement) ||
        (ts.isExpressionStatement(statement) && ts.isStringLiteral(statement.expression)) ||
        (ts.isBlock(statement) && statement.statements.every(inert));
}

function emptyValue(node) {
    if (!node) return true;
    while (ts.isParenthesizedExpression(node)) node = node.expression;
    return node.kind === ts.SyntaxKind.NullKeyword || node.kind === ts.SyntaxKind.FalseKeyword ||
        (ts.isIdentifier(node) && node.text === "undefined") ||
        (ts.isArrayLiteralExpression(node) && node.elements.length === 0) ||
        (ts.isObjectLiteralExpression(node) && node.properties.length === 0) ||
        (ts.isStringLiteral(node) && node.text === "");
}

parseSources(["js", "jsx", "mjs", "cjs"], (source, location, hard, semantic) => {
    function visit(node) {
        if (ts.isCatchClause(node)) {
            const statements = node.block.statements;
            if (statements.every(inert)) {
                hard.push(location(node) + " inert catch handler silently swallows failure.");
            } else {
                const active = statements.filter(statement => !inert(statement));
                if (active.length === 1 && ts.isReturnStatement(active[0]) && emptyValue(active[0].expression)) {
                    semantic.push(location(node) + " empty-value catch fallback requires contract review.");
                }
            }
        }
        // A syntactic .catch callback is not proof of a Promise or mandatory contract.
        if (ts.isCallExpression(node) && ts.isPropertyAccessExpression(node.expression) &&
            node.expression.name.text === "catch" && node.arguments.length) {
            const callback = node.arguments[0];
            if (ts.isArrowFunction(callback) || ts.isFunctionExpression(callback)) {
                const body = callback.body;
                if ((ts.isBlock(body) && (body.statements.every(inert) ||
                    (body.statements.length === 1 && ts.isReturnStatement(body.statements[0]) && emptyValue(body.statements[0].expression)))) ||
                    (!ts.isBlock(body) && emptyValue(body))) {
                    semantic.push(location(node) + " possible silent .catch callback fallback requires review.");
                }
            }
        }
        ts.forEachChild(node, visit);
    }
    visit(source);
});
