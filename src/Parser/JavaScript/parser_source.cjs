"use strict";

// The parser belongs to Inspecting, never to the inspected consumer.
const ts = require(__dirname + "/node_modules/typescript/lib/typescript.js");
const fs = require("node:fs");
if (ts.version !== "5.9.3") throw new Error("Unexpected Inspecting parser version");

function parseSources(extensions, inspect) {
    try {
        const files = JSON.parse(fs.readFileSync(0, "utf8"));
        if (!Array.isArray(files) || files.length === 0) throw new Error("Empty source inventory");
        const hard = [], semantic = [];
        for (const file of files) {
            const extension = file.path.split(".").pop();
            if (!extensions.includes(extension)) throw new Error("Unexpected source extension");
            const kind = extension === "tsx" ? ts.ScriptKind.TSX :
                extension === "jsx" ? ts.ScriptKind.JSX :
                ["js", "mjs", "cjs"].includes(extension) ? ts.ScriptKind.JS : ts.ScriptKind.TS;
            const source = ts.createSourceFile(file.path, file.source, ts.ScriptTarget.Latest, true, kind);
            if (source.parseDiagnostics.length) {
                const d = source.parseDiagnostics[0];
                throw new Error(file.path + ":" + (source.getLineAndCharacterOfPosition(d.start || 0).line + 1) + " parser diagnostic TS" + d.code);
            }
            const location = node => file.path + ":" + (source.getLineAndCharacterOfPosition(node.getStart(source)).line + 1);
            inspect(source, location, hard, semantic, file);
            if (hard.length + semantic.length > 1000) throw new Error("Candidate limit exceeded");
        }
        process.stdout.write(JSON.stringify({files: files.length, hard, semantic}));
    } catch (error) {
        process.stdout.write(JSON.stringify({error: String(error.message || error)}));
    }
}

module.exports = {ts, parseSources};
