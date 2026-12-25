import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

let input = '';
process.stdin.setEncoding('utf8');
for await (const chunk of process.stdin) input += chunk;
const { document: doc, maxPages, browser: executablePath } = JSON.parse(input);

const fontPath = new URL('../node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2', import.meta.url);
const fontData = await readFile(fontPath, 'base64');
const font = '@font-face { font-family: Inter; font-weight: 100 900; src: url(data:font/woff2;base64,' + fontData + ') format("woff2"); }';

const browser = await chromium.launch({
  ...(executablePath ? { executablePath } : { channel: 'chrome' }),
  chromiumSandbox: true,
});
try {
  const page = await browser.newPage({ offline: true, locale: 'en-US' });
  await page.setContent('<!doctype html><html lang="en"><head><meta charset="utf-8"><style>' + font + [
    'body { margin: 0; font: 11pt/1.55 Inter, sans-serif; overflow-wrap: anywhere; }',
    'h1 { font-size: 17pt; margin: 0 0 4pt; }',
    'p { font-size: 9pt; margin: 0 0 18pt; }',
    'article { white-space: pre-wrap; }',
  ].join('\n') + '</style></head><body><h1></h1><p></p><article></article></body></html>');
  await page.evaluate(async data => {
    document.querySelector('h1').textContent = data.title;
    document.querySelector('p').textContent = [data.status.toUpperCase(), 'Revision v' + data.revision, 'Exported ' + data.exported_at].join(' | ');
    document.querySelector('article').textContent = data.body_text;
    await document.fonts.ready;
    if ([...document.fonts].some(font => font.status === 'error')) throw new Error('Unable to load document fonts.');
  }, doc);
  const pdf = await page.pdf({
    format: 'Letter',
    margin: { top: '0.7in', right: '0.7in', bottom: '0.8in', left: '0.7in' },
    displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: '<div style="width:100%;text-align:center;font-size:10px">FameWoven &nbsp; Page <span class="pageNumber"></span> of <span class="totalPages"></span></div>',
    pageRanges: '1-' + (maxPages + 1),
    tagged: true,
  });
  const pages = pdf.toString('latin1').match(/\/Type\s*\/Page\b/g)?.length;
  if (!pages) throw new Error('Unable to count document pages.');
  if (pages > maxPages) process.exitCode = 2;
  else process.stdout.write(pdf);
} finally {
  await browser.close();
}
