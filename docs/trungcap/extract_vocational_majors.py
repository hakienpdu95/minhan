#!/usr/bin/env python3
"""Trích danh mục ngành, nghề GDNN (Thông tư 77/2026/TT-BGDĐT) từ 2 file HTML sang JSON.

Nguồn (cùng thư mục với script):
  - giaoducnghenghiep.html        Phụ lục I  — trung học nghề, trung cấp, cao đẳng (mã 6 số)
  - giaoducnghenghiepsocap.html   Phụ lục II — sơ cấp (mã 7 số)

Cần:  pip install beautifulsoup4
Dùng: python3 docs/trungcap/extract_vocational_majors.py [output.json]
      (mặc định ghi vào datafiles/vocational_majors.json)

Một mã 6 số dùng chung cho nhiều trình độ nên được tách thành một dòng cho mỗi trình độ.
Có lỗi thì in ra và thoát mã 1, không ghi file.
"""
import json
import re
import sys
from collections import Counter
from pathlib import Path

from bs4 import BeautifulSoup

HERE = Path(__file__).resolve().parent
SOURCES = {1: HERE / 'giaoducnghenghiep.html', 2: HERE / 'giaoducnghenghiepsocap.html'}
LEGAL = 'TT 77/2026/TT-BGDĐT, hiệu lực từ 01/12/2026'
APPENDIX_1 = {'THN': 'vocational_secondary', 'TC': 'intermediate', 'CĐ': 'college'}
APPENDIX_2 = {'SC': 'elementary'}
# Mã in sai ngay trong văn bản: suy ra từ vị trí trong bảng và việc trùng/không có nhóm cha.
MISPRINTS = {
    ('210332', 'Quay phim'): '210232',
    ('520614', 'Kiểm nghiệm chất lượng cao su'): '510614',
}
DEFAULT_OUT = HERE.parents[1] / 'datafiles' / 'vocational_majors.json'


def clean(cell):
    return re.sub(r'\s+', ' ', cell.get_text(' ')).strip()


def read_rows():
    """Trả về danh sách (phụ lục, mã, tên, ghi chú, các trình độ, số dòng) và danh sách lỗi."""
    rows, errors = [], []
    for appendix, path in SOURCES.items():
        soup = BeautifulSoup(path.read_text(encoding='utf-8'), 'html.parser')
        columns = 4 if appendix == 1 else 3
        for number, tr in enumerate(soup.find_all('tr'), 1):
            cells = [clean(td) for td in tr.find_all('td')]
            code = cells[0].replace(' ', '') if cells else ''
            if code.startswith('Mã') or not any(cells):
                continue  # dòng tiêu đề hoặc dòng trống
            if not code.isdigit() or len(cells) != columns:
                errors.append(f'{path.name} dòng {number}: không đọc được {cells}')
                continue
            name = cells[1]
            note = cells[2] if appendix == 1 else ''
            if (code, name) in MISPRINTS:
                printed, code = code, MISPRINTS[(code, name)]
                note = f'(văn bản in nhầm mã {printed}) {note}'.strip()
            levels = [x for x in re.split(r'[,\s]+', cells[-1]) if x]
            rows.append((appendix, code, name, note, levels, number))
    return rows, errors


def build(rows, errors):
    items, groups = [], {1: {}, 2: {}}
    for appendix, code, name, note, levels, number in rows:
        allowed = APPENDIX_1 if appendix == 1 else APPENDIX_2
        leaf = 6 if appendix == 1 else 7
        where = f'{SOURCES[appendix].name} dòng {number}, mã {code}'
        if not name:
            errors.append(f'{where}: thiếu tên')
        if len(code) in (2, 4):
            if levels:
                errors.append(f'{where}: nhóm ngành lại có trình độ {levels}')
            if code in groups[appendix]:
                errors.append(f'{where}: nhóm bị trùng')
            groups[appendix][code] = name
        elif len(code) == leaf:
            if not levels or set(levels) - set(allowed):
                errors.append(f'{where}: trình độ không hợp lệ {levels}')
            for level in levels:
                items.append((allowed.get(level, level), code, name, note or None, appendix))
        else:
            errors.append(f'{where}: độ dài mã bất thường')

    out, used = [], set()
    for education, code, name, note, appendix in items:
        for size, depth in ((2, 1), (4, 2)):
            prefix = code[:size]
            if prefix not in groups[appendix]:
                errors.append(f'Mã {code}: thiếu nhóm {prefix}')
            elif (education, prefix) not in used:
                used.add((education, prefix))
                out.append(row(education, prefix, groups[appendix][prefix], depth, None))
        if (education, code) in used:
            errors.append(f'Mã {code} trùng trong trình độ {education}')
        used.add((education, code))
        out.append(row(education, code, name, 3, note))

    for appendix, names in groups.items():
        leaves = [c for _, c, _, _, a in items if a == appendix]
        for code in names:
            if not any(c.startswith(code) for c in leaves):
                errors.append(f'Phụ lục {appendix}: nhóm {code} không có ngành')
    return out


def row(education, code, name, depth, note):
    return {'code': code, 'name': name, 'education_level': education, 'major_level': depth,
            'effective_info': LEGAL, 'note': (note if note.startswith('(văn bản') else f'Tên, mã trước 01/12/2026: {note}') if note else None, 'is_active': True}


def main():
    rows, errors = read_rows()
    out = build(rows, errors)
    print('Mã theo phụ lục và độ dài:', dict(sorted(Counter((r[0], len(r[1])) for r in rows).items())))
    print('Dòng theo trình độ và cấp:', dict(sorted(Counter((o['education_level'], o['major_level']) for o in out).items())))
    if errors:
        print(f'✗ {len(errors)} lỗi, không ghi file:')
        print('\n'.join('  - ' + e for e in errors[:40]))
        sys.exit(1)
    target = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT_OUT
    order = {'elementary': 0, 'vocational_secondary': 1, 'intermediate': 2, 'college': 3}
    out.sort(key=lambda o: (order[o['education_level']], o['code']))
    target.write_text(json.dumps(out, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(f'✓ Đã ghi {len(out)} dòng vào {target}')


if __name__ == '__main__':
    main()
