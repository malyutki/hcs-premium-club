#!/usr/bin/env python3
"""Składa resources/content/regulamin.html z regulamin.md. Tekstu nie zmienia, dokłada tylko znaczniki."""
import html
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / 'resources/content/regulamin.md'
TARGET = ROOT / 'resources/content/regulamin.html'


def inline(text: str) -> str:
    out = html.escape(text, quote=False)
    out = re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', out)
    return out.replace('PRO-NOO-BIOTICS', '<span class="nb">PRO-NOO-BIOTICS</span>')


def table(rows: list[str]) -> str:
    cells = [[c.strip() for c in r.strip().strip('|').split('|')] for r in rows if not re.match(r'^\|[-|]+\|$', r.strip())]
    head = ''.join(f'<th scope="col">{inline(c)}</th>' for c in cells[0])
    body = ''.join('<tr>' + ''.join(f'<td>{inline(c)}</td>' for c in row) + '</tr>' for row in cells[1:])
    return f'<div class="hc-legal-table"><table><thead><tr>{head}</tr></thead><tbody>{body}</tbody></table></div>'


def main() -> None:
    source = re.sub(r'<!--.*?-->\s*', '', SOURCE.read_text(encoding='utf-8'), flags=re.S)
    lines = source.split('\n')
    out: list[str] = []
    i = 0
    while i < len(lines):
        line = lines[i]
        if not line.strip():
            i += 1
        elif line.startswith('# '):
            out.append(f'<h1 class="hc-h2">{inline(line[2:])}</h1>')
            i += 1
        elif line.startswith('## '):
            out.append(f'<h2 class="hc-h3">{inline(line[3:])}</h2>')
            i += 1
        elif line.startswith('|'):
            rows = []
            while i < len(lines) and lines[i].startswith('|'):
                rows.append(lines[i])
                i += 1
            out.append(table(rows))
        elif re.match(r'^\d+\. ', line):
            items: list[str] = []
            while i < len(lines) and (re.match(r'^\d+\. ', lines[i]) or lines[i].startswith('    ')):
                current = lines[i]
                if re.match(r'^\d+\. ', current):
                    items.append(inline(re.sub(r'^\d+\. ', '', current)))
                    i += 1
                    continue
                nested: list[str] = []
                kind = 'ul' if current.strip().startswith('- ') else 'ol'
                while i < len(lines) and lines[i].startswith('    '):
                    nested.append(inline(re.sub(r'^\s*(- |[a-z]\. )', '', lines[i])))
                    i += 1
                attr = ' type="a"' if kind == 'ol' else ''
                items[-1] += f'<{kind}{attr}>' + ''.join(f'<li>{n}</li>' for n in nested) + f'</{kind}>'
            out.append('<ol>' + ''.join(f'<li>{item}</li>' for item in items) + '</ol>')
        else:
            out.append(f'<p>{inline(line)}</p>')
            i += 1
    TARGET.write_text('\n'.join(out) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
