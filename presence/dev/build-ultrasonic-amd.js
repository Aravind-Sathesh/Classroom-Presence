const fs = require('fs');
const path = require('path');

function convert(moduleName, exportNames, srcFile, outFile) {
    let src = fs.readFileSync(srcFile, 'utf8');
    const lines = src.split('\n');
    let i = 0;
    while (i < lines.length && (lines[i].startsWith('//') || lines[i].trim() === '')) {
        i++;
    }
    if (lines[i] && lines[i].trim().startsWith('/*')) {
        while (i < lines.length && !lines[i].includes('*/')) {
            i++;
        }
        i++;
        while (i < lines.length && lines[i].trim() === '') {
            i++;
        }
    }
    src = lines.slice(i).join('\n');
    src = src.replace(/export const (\w+) = /g, '_exports.$1 = ');
    const assign = exportNames.map((e) => `_exports.${e} = void 0;`).join('\n');
    const out = `define(${JSON.stringify(moduleName)},["exports"],(function(_exports){\n` +
        `"use strict";\n` +
        `Object.defineProperty(_exports,"__esModule",{value:!0});\n` +
        `${assign}\n${src}\n}));\n`;
    fs.writeFileSync(outFile, out);
    console.log('wrote', outFile, out.length);
}

const base = path.join(__dirname, '..', 'mod', 'presence', 'amd');
convert(
    'mod_presence/ultrasonic',
    ['initEmitter'],
    path.join(base, 'src', 'ultrasonic.js'),
    path.join(base, 'build', 'ultrasonic.min.js')
);
convert(
    'mod_presence/ultrasonic_listen',
    ['init'],
    path.join(base, 'src', 'ultrasonic_listen.js'),
    path.join(base, 'build', 'ultrasonic_listen.min.js')
);
