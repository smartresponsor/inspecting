"use strict";
const {ts, parseSources} = require("./parser_source.cjs");

parseSources(['ts', 'tsx', 'mts', 'cts'], (source, location, hard, semantic) => {
    function candidate(node, name) {
        semantic.push(location(node) + " declares reusable tooling type candidate " + name + ".");
    }

    for (const statement of source.statements) {
        if (ts.isClassDeclaration(statement) || ts.isInterfaceDeclaration(statement) || ts.isEnumDeclaration(statement) || ts.isTypeAliasDeclaration(statement)) {
            if (statement.name) candidate(statement, statement.name.text);
        } else if (ts.isVariableStatement(statement)) {
            for (const decl of statement.declarationList.declarations) {
                if (ts.isIdentifier(decl.name) && decl.initializer && ts.isClassExpression(decl.initializer)) {
                    candidate(decl, decl.name.text);
                }
            }
        }
    }
});
