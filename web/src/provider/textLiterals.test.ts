import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';

import ts from 'typescript';

/**
 * Guard: every text a user reads comes from `DesignStudioTexts` (`provider/texts.ts`), so a host can translate it.
 * The scan reads the source files of `src/` (tests and `texts.ts` excluded) and reports a word in
 * - JSX text,
 * - a string or template literal that reaches a JSX expression (a child, or a prop users read: `placeholder`,
 *   `title`, `aria-label`, `alt`, `label`, `description`, `…Label`, `…Placeholder`, `…Hint`, `…Title`, `…Text`),
 *   directly or through `? :`, `??`, `||`, `&&`, parentheses or a template,
 * - an object property or a default of a prop of such a name (`{ label: '…' }`, `{ description = '…' }`),
 * - the message of `notify.*()`, `confirm()`, `alert()`, `prompt()` and the fallback of `normalizeDddError()`.
 * A word is two letters in a row; codes, keys and class names never reach these places.
 */

const SOURCE_DIRECTORY = fileURLToPath(new URL('..', import.meta.url));

/** Literals that are no language. Keep it short; each entry says why. */
const ALLOWED_LITERALS: readonly { file: string; text: string; reason: string }[] = [
  { file: 'canvas/BoardNode.tsx', text: 'HTML', reason: 'file format name of the download choice' },
];

const VISIBLE_PROP_NAME =
  /^(placeholder|title|alt|label|description|aria-label|aria-description|aria-roledescription|aria-valuetext|aria-placeholder)$|(Label|Placeholder|Hint|Title|Text|Description)$/;
const MESSAGE_CALLEE = /(^|\.)(notify\.(success|error|info|warning|message)|confirm|alert|prompt|toast)$/;
const WORD = /\p{L}{2,}/u;
/** JSX text without its HTML entities (`&nbsp;` is no word). */
const jsxWords = (text: string) => text.replace(/&[a-zA-Z]+;/g, ' ');

interface Finding {
  file: string;
  line: number;
  text: string;
}

const sourceFiles = (directory: string): string[] =>
  readdirSync(directory).flatMap(name => {
    const path = join(directory, name);
    if (statSync(path).isDirectory()) return sourceFiles(path);
    if (!/\.tsx?$/.test(name) || name.endsWith('.test.ts') || name.endsWith('.d.ts')) return [];
    return relative(SOURCE_DIRECTORY, path) === join('provider', 'texts.ts') ? [] : [path];
  });

/** The static parts of a literal (a template's text between its `${…}`). */
const staticText = (node: ts.Node): string | null => {
  if (ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node)) return node.text;
  if (ts.isTemplateExpression(node)) return [node.head.text, ...node.templateSpans.map(span => span.literal.text)].join(' ');
  return null;
};

/** Where a literal's value ends up: climbs through the expressions that pass a value on unchanged. */
const isVisibleSink = (literal: ts.Node): boolean => {
  let node: ts.Node = literal;
  for (;;) {
    const parent = node.parent;
    if (!parent) return false;
    if (ts.isParenthesizedExpression(parent) || ts.isTemplateSpan(parent) || ts.isTemplateExpression(parent)) {
      node = parent;
    } else if (ts.isConditionalExpression(parent)) {
      if (parent.condition === node) return false;
      node = parent;
    } else if (ts.isBinaryExpression(parent)) {
      const operator = parent.operatorToken.kind;
      const passesOn =
        operator === ts.SyntaxKind.QuestionQuestionToken ||
        operator === ts.SyntaxKind.BarBarToken ||
        (operator === ts.SyntaxKind.AmpersandAmpersandToken && parent.right === node) ||
        operator === ts.SyntaxKind.PlusToken;
      if (!passesOn) return false;
      node = parent;
    } else if (ts.isJsxExpression(parent)) {
      const holder = parent.parent;
      if (ts.isJsxAttribute(holder)) return VISIBLE_PROP_NAME.test(holder.name.getText());
      return ts.isJsxElement(holder) || ts.isJsxFragment(holder);
    } else if (ts.isJsxAttribute(parent)) {
      return VISIBLE_PROP_NAME.test(parent.name.getText());
    } else if (ts.isBindingElement(parent) || ts.isParameter(parent)) {
      return parent.initializer === node && VISIBLE_PROP_NAME.test(parent.name.getText());
    } else if (ts.isPropertyAssignment(parent)) {
      return parent.initializer === node && VISIBLE_PROP_NAME.test(parent.name.getText());
    } else if (ts.isCallExpression(parent)) {
      const callee = parent.expression.getText();
      if (MESSAGE_CALLEE.test(callee)) return parent.arguments[0] === node;
      return callee.endsWith('normalizeDddError') && parent.arguments[1] === node;
    } else {
      return false;
    }
  }
};

/** The allowlist entries a scan matched. */
const usedAllowlistEntries = new Set<(typeof ALLOWED_LITERALS)[number]>();

const findUntranslatedLiterals = (): Finding[] =>
  sourceFiles(SOURCE_DIRECTORY).flatMap(path => {
    const file = relative(SOURCE_DIRECTORY, path);
    const source = ts.createSourceFile(
      path,
      readFileSync(path, 'utf8'),
      ts.ScriptTarget.Latest,
      true,
      path.endsWith('.tsx') ? ts.ScriptKind.TSX : ts.ScriptKind.TS
    );
    const findings: Finding[] = [];
    const report = (node: ts.Node, text: string) => {
      const trimmed = text.trim();
      const allowed = ALLOWED_LITERALS.find(entry => entry.file === file && entry.text === trimmed);
      if (allowed) {
        usedAllowlistEntries.add(allowed);
        return;
      }
      findings.push({ file, line: source.getLineAndCharacterOfPosition(node.getStart()).line + 1, text: trimmed });
    };
    const visit = (node: ts.Node) => {
      if (ts.isJsxText(node) && WORD.test(jsxWords(node.text))) report(node, node.text);
      const text = staticText(node);
      if (text !== null && WORD.test(text) && isVisibleSink(node)) report(node, node.getText());
      ts.forEachChild(node, visit);
    };
    visit(source);
    return findings;
  });

describe('user-visible texts', () => {
  it('come from DesignStudioTexts, not from English literals in the components', () => {
    const findings = findUntranslatedLiterals().map(finding => `${finding.file}:${finding.line} ${finding.text}`);
    assert.equal(
      findings.length,
      0,
      `Move these texts into DesignStudioTexts (provider/types.ts, provider/texts.ts, README "Texts") or, when they are no language, into ALLOWED_LITERALS with a reason:\n${findings.join('\n')}`
    );
  });

  it('keeps the allowlist in use', () => {
    findUntranslatedLiterals();
    for (const entry of ALLOWED_LITERALS) {
      assert.ok(usedAllowlistEntries.has(entry), `${entry.file} no longer shows ${entry.text}: drop the entry`);
    }
  });

  it('finds a literal the way it is written in a component', () => {
    const source = ts.createSourceFile(
      'probe.tsx',
      "const a = <p title={isOpen ? 'Close it' : `Open ${name}`}>Hello {count ?? 'none'}</p>;",
      ts.ScriptTarget.Latest,
      true,
      ts.ScriptKind.TSX
    );
    const found: string[] = [];
    const visit = (node: ts.Node) => {
      if (ts.isJsxText(node) && WORD.test(jsxWords(node.text))) found.push(node.text.trim());
      const text = staticText(node);
      if (text !== null && WORD.test(text) && isVisibleSink(node)) found.push(node.getText());
      ts.forEachChild(node, visit);
    };
    visit(source);
    assert.deepEqual(found, ["'Close it'", '`Open ${name}`', 'Hello', "'none'"]);
  });
});
