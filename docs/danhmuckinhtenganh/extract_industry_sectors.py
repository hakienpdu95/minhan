"""Trích xuất Hệ thống ngành kinh tế Việt Nam từ data.html ra industry_sectors.json.

Trong bảng gốc, một dòng có thể mang mã của NHIỀU cấp khi cấp con chỉ có đúng một
ngành trùng tên với cấp cha (VD: "0111 | 01110 | Trồng lúa"). Mỗi mã là một nút riêng
của cây — không được bỏ mã cấp trung gian, nếu không số liệu theo cấp 2-4 sẽ hụt.

Cách chạy: python3 extract_industry_sectors.py [đường-dẫn-output]
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

from bs4 import BeautifulSoup

HERE = Path(__file__).resolve().parent
# Số ký tự của mã theo cấp: cấp 1 là chữ cái, cấp 2-5 là 2-5 chữ số.
CODE_PATTERN = {1: r'[A-Z]', 2: r'\d{2}', 3: r'\d{3}', 4: r'\d{4}', 5: r'\d{5}'}


def extract(html: str) -> tuple[list[dict], list[str]]:
    soup = BeautifulSoup(html, 'html.parser')
    nodes: dict[str, dict] = {}
    errors: list[str] = []
    section = None
    totals: dict[int, int] = {}

    for table in soup.find_all('table'):
        for row in table.find_all('tr')[1:]:
            cols = row.find_all('td')
            if len(cols) < 6:
                continue
            cells = [re.sub(r'\s+', ' ', col.text).strip() for col in cols[:6]]
            # Dòng cuối bảng: tổng số ngành từng cấp — dùng để tự kiểm tra kết quả.
            if all(re.fullmatch(r'\d+', cell) for cell in cells[:5]) and not cells[5]:
                totals = {i + 1: int(cell) for i, cell in enumerate(cells[:5])}
                continue

            # Suy cấp từ độ dài mã thay vì vị trí cột: nguồn có dòng bị lệch cột (66122).
            codes, names = [], []
            for cell in cells:
                level = next((l for l, p in CODE_PATTERN.items() if re.fullmatch(p, cell)), None)
                if level:
                    codes.append((level, cell))
                elif cell:
                    names.append(cell)
            if len(names) != 1 or not codes:
                if names or codes:
                    errors.append(f'dòng không đọc được: {cells}')
                continue
            name = names[0]

            for level, code in codes:
                if level == 1:
                    section = code
                if code in nodes:
                    errors.append(f'trùng mã {code}: {nodes[code]["name"]!r} / {name!r}')
                    continue
                nodes[code] = {
                    'code': code,
                    'name': name,
                    'level': level,
                    # Cấp 2 thuộc ngành cấp 1 đang mở; từ cấp 3 cha là chính tiền tố của mã.
                    'parent_code': None if level == 1 else section if level == 2 else code[:-1],
                    'is_active': True,
                }

    for node in nodes.values():
        parent = node['parent_code']
        if parent is not None and parent not in nodes:
            errors.append(f'mã {node["code"]} thiếu cha {parent} ({node["name"]})')
    parents = {node['parent_code'] for node in nodes.values()}
    for node in nodes.values():
        if node['level'] < 5 and node['code'] not in parents:
            errors.append(f'mã {node["code"]} cấp {node["level"]} không có cấp con ({node["name"]})')

    counts = dict(sorted(Counter(node['level'] for node in nodes.values()).items()))
    if counts != totals:
        errors.append(f'số ngành theo cấp {counts} khác dòng tổng của nguồn {totals}')

    return list(nodes.values()), errors


if __name__ == '__main__':
    output = Path(sys.argv[1]) if len(sys.argv) > 1 else HERE.parents[1] / 'datafiles/industry_sectors.json'
    sectors, problems = extract((HERE / 'data.html').read_text(encoding='utf-8'))
    print('Số ngành theo cấp:', dict(sorted(Counter(s['level'] for s in sectors).items())))
    if problems:
        print('✗ Không ghi file, nguồn có lỗi:', *problems, sep='\n  - ')
        sys.exit(1)
    output.write_text(json.dumps(sectors, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(f'✓ Đã ghi {len(sectors)} ngành vào {output}')
