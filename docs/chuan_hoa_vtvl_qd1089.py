#!/usr/bin/env python3
"""Chuẩn hóa Phụ lục I, II của Quyết định 1089/QĐ-UBND (xã Hàm Giang, tỉnh Vĩnh Long) thành dữ liệu có cấu trúc.

    pip install pdfplumber
    python3 docs/chuan_hoa_vtvl_qd1089.py trich     # PDF → bản gốc JSON + bảng rà soát CSV (giữ quyết định đã điền)
    python3 docs/chuan_hoa_vtvl_qd1089.py ap-dung   # bản gốc + quyết định trong CSV → bản chuẩn hóa JSON

Script không sửa nội dung: lỗi nghiệp vụ chỉ được gắn cờ, và chỉ đổi khi có người duyệt ghi trong CSV. Quy trình: docs/chuan-hoa-vtvl-qd1089.md.
"""
import argparse
import csv
import hashlib
import json
import os
import re
import sys
import unicodedata
from collections import Counter, defaultdict
from datetime import date
from multiprocessing import Pool
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'spec' / 'normalized'
BASELINE, REVIEW, STANDARD = OUT / 'qd1089-goc.json', OUT / 'qd1089-ra-soat.csv', OUT / 'qd1089-chuan-hoa.json'
FILES = [('I', 'spec/PhulucI.signed-2.pdf'), ('II', 'spec/PhulucII.signed.pdf')]

# mã nội bộ, nhóm, tên chuẩn, các cách ghi khác trong văn bản
COMPETENCIES = [
    ('NL-CHUNG-01', 'Năng lực chung', 'Đạo đức và bản lĩnh', []),
    ('NL-CHUNG-02', 'Năng lực chung', 'Tổ chức thực hiện công việc', []),
    ('NL-CHUNG-03', 'Năng lực chung', 'Soạn thảo và ban hành văn bản', []),
    ('NL-CHUNG-04', 'Năng lực chung', 'Giao tiếp ứng xử', []),
    ('NL-CHUNG-05', 'Năng lực chung', 'Quan hệ phối hợp', []),
    ('NL-CHUNG-06', 'Năng lực chung', 'Sử dụng công nghệ thông tin', []),
    ('NL-CHUNG-07', 'Năng lực chung', 'Sử dụng ngoại ngữ',
     ['Sử dụng ngoại ngữ; Sử dụng được tiếng dân tộc nếu công tác ở vùng dân tộc thiểu số mà vị trí việc làm yêu cầu']),
    ('NL-CM-01', 'Năng lực chuyên môn', 'Tham mưu xây dựng văn bản', ['Xây dựng văn bản']),
    ('NL-CM-02', 'Năng lực chuyên môn', 'Hướng dẫn thực hiện văn bản', []),
    ('NL-CM-03', 'Năng lực chuyên môn', 'Kiểm tra thực hiện văn bản', []),
    ('NL-CM-04', 'Năng lực chuyên môn', 'Thẩm định văn bản', []),
    ('NL-CM-05', 'Năng lực chuyên môn', 'Tổ chức thực hiện văn bản', []),
    ('NL-QL-01', 'Năng lực quản lý', 'Tư duy chiến lược', []),
    ('NL-QL-02', 'Năng lực quản lý', 'Quản lý sự thay đổi', []),
    ('NL-QL-03', 'Năng lực quản lý', 'Ra quyết định', []),
    ('NL-QL-04', 'Năng lực quản lý', 'Quản lý nguồn lực', []),
    ('NL-QL-05', 'Năng lực quản lý', 'Phát triển nhân viên', []),
]

# Tiêu đề bảng → phần của bản mô tả.
SECTIONS = [
    ('header', r'^Tên ([Vv]ị trí việc làm|VTVL)'), ('tasks', r'^TT \| Các nhiệm vụ'), ('internal', r'^Được quản lý trực'), ('external', r'^Cơ quan, đơn vị có quan hệ'),
    ('authority', r'^TT \| Quyền hạn'), ('conditions', r'^Nội dung \| Điều kiện'), ('requirements', r'^Nhóm yêu cầu'), ('competencies', r'^Nhóm năng'),
]
COLUMNS = {
    'tasks': ['no', 'name', 'detail', 'output', 'criteria'], 'internal': ['managed_by', 'manages', 'coordinates'], 'external': ['party', 'nature'],
    'authority': ['no', 'text'], 'requirements': ['label', 'text'], 'competencies': ['group', 'name', 'level'],
}
CONDITIONS = [('equipment', r'^Trang thiết bị'), ('environment', r'^Tính chất công việc'), ('autonomy', r'^Mức độ tự chủ'), ('support', r'^Sự hỗ trợ')]
REQUIREMENTS = [('education', r'^Trình độ'), ('training', r'^Bồi dưỡng'), ('experience', r'^Kinh nghiệm'), ('qualities', r'^Phẩm chất'), ('other', r'^Các yêu cầu')]


# ── Đọc PDF ────────────────────────────────────────────────────────────────────────────────────────────────────────

def tidy(text, items=False):
    """Chỉ nối dòng bị ngắt do khổ cột và gộp khoảng trắng; xuống dòng ở gạch đầu dòng, số thứ tự và câu mới. Không đổi chữ.
    `items`: danh sách mỗi dòng một món (trang thiết bị), dòng nào viết hoa đầu là một món mới."""
    out = []
    for line in unicodedata.normalize('NFC', text or '').split('\n'):
        line = re.sub(r'\s+', ' ', line).strip()
        if not line:
            continue
        new_item = (items and line[0].isupper()) or re.match(r'[-•+–] ?\S|\d{1,2}[.)] ?[^\W\d]', line) or (out and re.search(r'[.;:]$', out[-1]) and line[0].isupper())
        if out and not new_item:
            out[-1] += ' ' + line
        else:
            out.append(line)
    return '\n'.join(out)


def read_page(job):
    """Bảng (kèm tọa độ ô) và chữ ngoài bảng của một trang."""
    import pdfplumber
    path, number = job
    with pdfplumber.open(ROOT / path) as pdf:
        page = pdf.pages[number - 1]
        found = [t for t in page.find_tables() if len(t.rows) and max(len([c for c in r.cells if c]) for r in t.rows) > 1]
        inside = lambda a, b: a[0] >= b[0] - 2 and a[1] >= b[1] - 2 and a[2] <= b[2] + 2 and a[3] <= b[3] + 2
        # Nền tô chữ bị nhận nhầm thành bảng: nằm trong bảng khác, hoặc hẹp hơn hẳn bảng thật.
        found = [t for t in found if t.bbox[2] - t.bbox[0] > 380 and not any(o is not t and inside(t.bbox, o.bbox) for o in found)]
        blocks = []
        for table in found:
            rows, every = [], [c for r in table.rows for c in r.cells if c]
            # Khung kẻ quanh dòng chữ bên trong một ô không phải là ô: bỏ ô lồng trong ô khác và khe hẹp dưới 12 điểm.
            real = lambda c, every=every: c[2] - c[0] >= 12 and not any(o != c and inside(c, o) for o in every)
            for row in table.rows:
                cells = []
                for cell in row.cells:
                    if cell and real(cell):
                        x0 = min([c[0] for c in every if c[2] - c[0] < 12 and abs(c[2] - cell[0]) < 1 and c[1] - 1 <= cell[1] and cell[3] <= c[3] + 1] + [cell[0]])
                        # Lấy chữ theo tâm ký tự để chữ sát đường kẻ không lọt sang ô bên cạnh.
                        text = page.filter(lambda o, b=(x0, *cell[1:]): o['object_type'] == 'char' and b[0] <= (o['x0'] + o['x1']) / 2 < b[2] and b[1] <= (o['top'] + o['bottom']) / 2 < b[3])
                        cells.append({'x0': x0, 'x1': cell[2], 'top': cell[1], 'bottom': cell[3], 'text': text.extract_text() or ''})
                rows.append(cells)
            blocks.append({'top': table.bbox[1], 'rows': [r for r in rows if r]})
        outside = page
        for table in found:
            box = table.bbox
            outside = outside.filter(lambda o, box=box: not (o.get('top') is not None and o['object_type'] == 'char'
                                                             and box[1] - 1 <= (o['top'] + o['bottom']) / 2 <= box[3] + 1 and box[0] - 1 <= (o['x0'] + o['x1']) / 2 <= box[2] + 1))
        for line in outside.extract_text_lines(return_chars=False):
            blocks.append({'top': line['top'], 'line': line['text']})
        return path, number, sorted(blocks, key=lambda b: b['top'])


def append(row, column, text):
    row[column] = (row.get(column, '') + '\n' + text).strip('\n')


class Builder:
    """Ghép các trang thành từng vị trí. Bảng bị ngắt trang được nối theo vị trí cột, không theo số ô."""

    def __init__(self):
        self.positions = []

    def start(self, appendix, page):
        self.now = {'appendix': appendix, 'pages': [page, page], 'header': [], 'objective': '', 'stray': [], 'raw': defaultdict(list)}
        self.positions.append(self.now)
        self.section, self.edges = 'header', None

    def page(self, appendix, number, blocks):
        first = True
        for block in blocks:
            if 'line' in block:
                self.line(block['line'], number)
                continue
            rows = block['rows']
            title = re.sub(r'\s+', ' ', ' | '.join(c['text'] for c in rows[0]))
            section = next((name for name, pattern in SECTIONS if re.search(pattern, title)), None)
            if section == 'header':
                self.start(appendix, number)
            self.now['pages'][1] = number
            if section:
                self.section = section
            self.table(rows, bool(section), number, first and not section)
            first = False

    def line(self, text, number):
        text = re.sub(r'\s+', ' ', text).strip()
        if not self.positions or text == str(number) or re.search(r'^PHỤ LỤC|^BẢN MÔ TẢ|^\( ?Kèm theo|^của Ủy ban nhân dân xã Hàm Giang\)', text):
            return
        if re.match(r'^1 ?[-.] ?Mục tiêu', text):
            self.section = 'objective'
            if len(text) > 32:
                self.now['stray'].append((number, text))
        elif re.match(r'^[2-7](\.\d)?\.? ?[-.]? ?(Nhiệm vụ, công|Mối quan hệ|Bên |Phạm vi|Điều kiện|Yêu cầu)', text):
            self.section = 'between'
        elif self.section == 'objective':
            self.now['objective'] += '\n' + text
            self.now['pages'][1] = number
        elif self.section == 'requirements' and number > self.now['pages'][1]:
            self.now['raw']['requirements'].append({'text': text, 'page': number})  # chữ tràn khỏi bảng ở đầu trang sau
        else:
            self.now['stray'].append((number, text))

    def table(self, rows, has_title, number, continued):
        section = self.section
        if section == 'header':
            self.now['header'] = [[c['text'] for c in r] for r in rows]
            return
        if section == 'conditions':
            self.conditions(rows[1:] if has_title else rows, number, continued)
            return
        if section not in COLUMNS:
            raise SystemExit(f'Trang {number}: bảng không rõ thuộc phần nào: {rows[0]}')
        names = COLUMNS[section]
        if has_title:
            body = 2 if section == 'tasks' else 1
            # Bảng "Bên ngoài" có tiêu đề rộng hơn cột thật, nên lấy mép cột từ dòng dữ liệu.
            cells = rows[1] if section == 'external' and len(rows) > 1 and len(rows[1]) == 2 else rows[0]
            if section == 'tasks':
                cells = sorted([c for c in rows[0] if 'Các nhiệm vụ' not in c['text']] + rows[1], key=lambda c: c['x0'])
            self.edges = [c['x0'] for c in cells][:len(names)]
            if section == 'competencies':
                self.now['raw']['level_title'] = [tidy(rows[0][-1]['text'])]
            rows = rows[body:]
        target = self.now['raw'][section]
        cell_id = (number, 0)
        for i, cells in enumerate(rows):
            row = {'page': number}
            for cell in cells:
                column = names[min(range(len(self.edges)), key=lambda k: abs(self.edges[k] - cell['x0']))]
                append(row, column, cell['text'])
                if column == 'level':
                    cell_id = (number, round(cell['top']))
            if section == 'competencies':
                row['level_cell'] = cell_id  # dòng không có ô cấp độ riêng thuộc ô gộp phía trên
            key = {'tasks': 'no', 'authority': 'no', 'requirements': 'label', 'internal': 'managed_by', 'external': 'party'}.get(section)
            if i == 0 and continued and target and key and not self.is_new(section, row, key, target[-1]):
                for column in names:
                    if row.get(column):
                        append(target[-1], column, row[column])
                continue
            if section == 'tasks' and target and not tidy(row.get('no', '')) and tidy(row.get('name', ''))[:1].islower() and not row.get('detail'):
                append(target[-1], 'name', row['name'])  # dòng chữ thứ hai của một ô trải rộng
                continue
            target.append(row)

    @staticmethod
    def is_new(section, row, key, last):
        """Dòng đầu trang nối tiếp dòng cuối trang trước, trừ khi nó tự mang số thứ tự, nhãn, hoặc là câu mới sau một câu đã trọn."""
        label = tidy(row.get(key, ''))
        if section == 'authority':
            return bool(re.match(r'\d', label)) or (tidy(row.get('text', ''))[:1].isupper() and not last['text'].rstrip().endswith((',', ';')) and re.match(r'^(Được|Thẩm|Có|Không)', row['text']) is not None)
        if section == 'tasks':
            return bool(re.match(r'\d', label))
        if section == 'requirements':
            return any(re.match(p, label) for _, p in REQUIREMENTS)
        return False

    def conditions(self, rows, number, continued):
        target = self.now['raw']['conditions']
        for i, cells in enumerate(rows):
            texts = [tidy(c['text']) for c in cells]
            label = next((k for k, p in CONDITIONS if re.match(p, texts[0])), None)
            kinds = [('own' if t == 'Dùng riêng' else 'shared') for t in texts if t in ('Dùng riêng', 'Dùng chung')]
            if label:
                self.condition = label
            if kinds:
                self.kinds = kinds
                continue
            body = [c['text'] for c in cells]
            if label or (len(body) > 1 and i == 0 and continued):
                body = body[1:]  # ô nhãn, kể cả phần nhãn bị ngắt sang trang sau
            if self.condition == 'equipment':
                for kind, text in zip(self.kinds, body):
                    target.append({'key': f'equipment_{kind}', 'text': text, 'page': number})
            else:
                target.append({'key': self.condition, 'text': '\n'.join(body), 'page': number})


def levels(rows):
    """Cấp độ của ô gộp áp cho mọi dòng nó phủ, kể cả khi ô bị ngắt sang trang sau."""
    cells = []
    for row in rows:
        key = row.get('level_cell')
        if not cells or cells[-1]['key'] != key:
            cells.append({'key': key, 'rows': [], 'text': ''})
        cells[-1]['rows'].append(row)
        cells[-1]['text'] = cells[-1]['text'] or tidy(row.get('level', ''))
    for i, cell in enumerate(cells):
        before = cells[i - 1] if i else None
        if before and before['key'][0] != cell['key'][0] and (len(cell['rows']) > 1 or len(before['rows']) > 1) and (not cell['text'] or not before['text']):
            text = cell['text'] or before['text']
            cell['text'] = before['text'] = text
    return [(row, cell['text'], len(cell['rows']) > 1) for cell in cells for row in cell['rows']]


def finish(draft, order):
    """Từ dữ liệu ghép trang sang cấu trúc cuối."""
    header, code, effective = draft['header'], '', ''
    fields = {}
    for row in header:
        joined = [tidy(t).replace('\n', ' ') for t in row]
        for text in joined:
            if m := re.match(r'Tên (?:[Vv]ị trí việc làm|VTVL): ?(.*)', text):
                fields['title'] = m[1]
            elif m := re.match(r'Mã vị trí việc làm: ?(.*)', text):
                code = m[1]
            elif m := re.match(r'Ngày bắt đầu thực hiện: ?(.*)', text):
                effective = m[1]
        if len(row) > 1:
            for key, pattern in [('rank', r'^Ngạch'), ('location', r'^Địa điểm'), ('process', r'^Quy trình')]:
                if re.match(pattern, joined[0]):
                    fields[key], fields[key + '_label'] = tidy(row[-1]), joined[0]
    raw = draft['raw']
    group = 'LĐQL' if draft['appendix'] == 'I' else 'CMNV'
    index = {re.sub(r'\W+', ' ', n).strip().lower(): c for c in COMPETENCIES for n in [c[2], *c[3]]}

    competencies, group_name = [], ''
    merged_rows = []
    for row in raw['competencies']:
        if not tidy(row.get('name', '')):
            continue
        merged_rows.append(row)
    for row, level, merged in levels(merged_rows):
        name = tidy(row['name']).replace('\n', ' ')
        known = index.get(re.sub(r'\W+', ' ', name).strip().lower())
        digits = re.fullmatch(r'([1-5])\s*[-–]?\s*([1-5])', level)
        competencies.append({'code': known and known[0], 'group': known and known[1], 'raw_name': name, 'raw_level': level,
                             'level_min': int(digits[1]) if digits else None, 'level_max': int(digits[2]) if digits else None, 'merged_cell': merged, 'page': row['page']})

    conditions, requirements = defaultdict(str), {k: '' for k, _ in REQUIREMENTS}
    for row in raw['conditions']:
        conditions[row['key']] = (conditions[row['key']] + '\n' + row['text']).strip()
    key = None
    for row in raw['requirements']:
        label = tidy(row.get('label', '')).replace('\n', ' ')
        key = next((k for k, p in REQUIREMENTS if re.match(p, label)), key)  # dòng không mang nhãn thuộc nhóm ngay trên
        if key is None:
            raise SystemExit(f"Trang {row['page']}: nhóm yêu cầu không nhận ra: {row}")
        requirements[key] = (requirements[key] + '\n' + row.get('text', '')).strip()

    clean_code = re.sub(r'\s+', '', code)
    return {
        'id': f"{draft['appendix']}-{order:02d}", 'code': clean_code, 'raw_code': code, 'group': group, 'title': fields.get('title', ''), 'rank': fields.get('rank', ''), 'rank_label': fields.get('rank_label', ''),
        'effective': effective, 'location': fields.get('location', ''), 'process': fields.get('process', ''), 'process_label': fields.get('process_label', ''),
        'source': {'file': dict(FILES)[draft['appendix']], 'pages': draft['pages']},
        'objective': tidy(draft['objective']),
        'tasks': [{'no': tidy(r.get('no', '')).replace('\n', ' '), 'name': tidy(r.get('name', '')), 'detail': tidy(r.get('detail', '')), 'output': tidy(r.get('output', '')), 'criteria': tidy(r.get('criteria', '')), 'page': r['page']} for r in raw['tasks']],
        'relations': {'internal': [{k: tidy(r.get(k, '')) for k in COLUMNS['internal']} for r in raw['internal']], 'external': [{k: tidy(r.get(k, '')) for k in COLUMNS['external']} for r in raw['external']]},
        'authority': [{'no': tidy(r.get('no', '')), 'text': tidy(r.get('text', '')), 'page': r['page']} for r in raw['authority']],
        'conditions': {k: tidy(conditions[k], k.startswith('equipment')) for k in ['equipment_own', 'equipment_shared', 'environment', 'autonomy', 'support']},
        'requirements': {k: tidy(v) for k, v in requirements.items()},
        'competency_level_title': raw['level_title'][0].replace('\n', ' '),
        'competencies': competencies,
        'outside_tables': [{'page': n, 'text': t} for n, t in draft['stray']],
    }


def extract():
    try:
        import pdfplumber  # noqa: F401
    except ImportError:
        raise SystemExit('Thiếu thư viện pdfplumber. Cài bằng: pip install pdfplumber')
    pages, files = read_pages()
    return build(pages, files)


def read_pages():
    import pdfplumber
    jobs, files = [], []
    for appendix, path in FILES:
        with pdfplumber.open(ROOT / path) as pdf:
            count = len(pdf.pages)
        jobs += [(path, n) for n in range(1, count + 1)]
        files.append({'appendix': appendix, 'file': path, 'pages': count, 'sha256': hashlib.sha256((ROOT / path).read_bytes()).hexdigest()})
    with Pool(min(4, os.cpu_count() or 1)) as pool:
        return pool.map(read_page, jobs, chunksize=4), files


def build(pages, files):
    builder, appendix_of = Builder(), {path: a for a, path in FILES}
    for path, number, blocks in pages:
        builder.page(appendix_of[path], number, blocks)
    order, positions = Counter(), []
    for draft in builder.positions:
        order[draft['appendix']] += 1
        positions.append(finish(draft, order[draft['appendix']]))
    return {
        'document': {'number': '1089/QĐ-UBND', 'issued_on': '2026-07-23', 'issued_by': 'Ủy ban nhân dân xã Hàm Giang, tỉnh Vĩnh Long', 'files': files},
        'competencies': [{'code': c, 'group': g, 'name': n, 'aliases': a, 'definition': None} for c, g, n, a in COMPETENCIES],
        'positions': positions,
    }


# ── Bắt lỗi ────────────────────────────────────────────────────────────────────────────────────────────────────────

# Lỗi chính tả thấy trong văn bản: mẫu tìm → gợi ý. Gợi ý chỉ hiện trong bảng rà soát, không tự áp dụng.
TYPOS = [
    (r'\bbanh hành\b', 'ban hành'), (r'\blưu trũ\b', 'lưu trữ'), (r'\bđén\b', 'đến'), (r'\bKế hoach\b', 'Kế hoạch'), (r'\bkhoa hoc\b', 'khoa học'), (r'\bđể xuất\b', 'đề xuất'),
    (r'\bCông nhệ\b', 'Công nghệ'), (r'\btương trở lên\b', 'tương đương trở lên'), (r'\bđề được kiểm duyệt\b', 'đề án được kiểm duyệt'), (r'\btổng kết được hành\b', 'tổng kết được ban hành'),
    (r'các1 \. hoạt', 'các hoạt'), (r'\btrong lĩnh vực trong lĩnh vực lĩnh vực\b', 'trong lĩnh vực'), (r'\blĩnh vực lĩnh vực\b(?<!trong lĩnh vực lĩnh vực)', 'lĩnh vực'), (r'\bvề về\b', 'về'),
    (r'\bđề án của về:?', 'đề án về'), (r'\bvề lĩnh vực về\b', 'về lĩnh vực'), (r'\bthuộc phạm vi quản lý thuộc phạm vi quản lý\b', 'thuộc phạm vi quản lý'), (r'thông tin\., chuyển', 'thông tin, chuyển'),
    (r'kiểm soát thủ tục hành chính, thủ tục hành chính', 'kiểm soát thủ tục hành chính'), (r'công nghệ thông tin công nghệ thông tin', 'công nghệ thông tin'), (r'chất lượng, chất chất lượng', 'chất lượng'),
]

# Lỗi nội dung tìm ra khi đọc: vị trí, trường, đoạn trích nguyên văn, loại, mức, nhận xét. Script dừng nếu đoạn trích không còn khớp.
FINDINGS = [
    ('II-02', 'objective', 'tham mưu, giúp việc cho Hội đồng nhân dân, các Ban của Hội đồng nhân dân cấp xã', 'SAI_LINH_VUC', 'cao', 'Trùng nhiệm vụ của CMNV-01 (giúp việc Hội đồng nhân dân), trong khi vị trí này phụ trách lĩnh vực Văn phòng.'),
    ('II-06', 'process', 'Bộ Kế hoạch và đầu tư', 'CO_QUAN_CU', 'trung bình', 'Bộ này đã sáp nhập vào Bộ Tài chính từ tháng 3/2025, trước ngày ban hành quyết định.'),
    ('II-06', 'relations.internal.0.manages', 'Lãnh đạo cấp phòng', 'QUAN_HE_NGUOC', 'trung bình', 'Cột "Quản lý trực tiếp" của một chuyên viên lại ghi lãnh đạo cấp phòng. Cần rõ đây là người quản lý hay người được quản lý.'),
    ('II-08', 'tasks.1.criteria', 'lĩnh vực quản lý công nghiệp trong nước', 'SAI_LINH_VUC', 'cao', 'Nội dung của vị trí công thương (CMNV-12); vị trí này phụ trách đăng ký hộ kinh doanh, kinh tế tập thể.'),
    ('II-08', 'requirements.other', 'có kiến thức am hiểu về lĩnh vực xuất nhập khẩu và xúc tiến thương mại', 'SAI_LINH_VUC', 'cao', 'Trùng nguyên văn yêu cầu của CMNV-12 (công thương).'),
    ('II-08', 'requirements.other', 'cải tiến nghiệp vụ quản lý công nghiệp', 'SAI_LINH_VUC', 'cao', 'Trùng nguyên văn yêu cầu của CMNV-12 (công thương).'),
    ('II-08', 'requirements.other', 'về công tác quản lý công nghiệp', 'SAI_LINH_VUC', 'cao', 'Trùng nguyên văn yêu cầu của CMNV-12 (công thương).'),
    ('II-08', 'requirements.other', 'xu hướng phát triển của lĩnh vực xuất nhập khẩu và xúc tiến thương mại', 'SAI_LINH_VUC', 'cao', 'Trùng nguyên văn yêu cầu của CMNV-12 (công thương).'),
    ('II-11', 'tasks.0.detail', 'hoạt động đầu tư xây dựng; phát triển đô thị; hạ tầng kỹ thuật đô thị; vật liệu xây dựng; nhà ở; công sở; giao thông', 'SAI_LINH_VUC', 'cao', 'Gồm cả lĩnh vực của CMNV-10; vị trí này chỉ phụ trách giao thông.'),
    ('II-14', 'process', 'đối với nông sản, thủy sản, muối', 'THIEU_NOI_DUNG', 'thấp', 'Tên vị trí có "lâm sản", đoạn này không có.'),
    ('II-14', 'objective', 'đối với nông sản, thủy sản, muối', 'THIEU_NOI_DUNG', 'thấp', 'Tên vị trí có "lâm sản", đoạn này không có.'),
    ('II-21', 'tasks.2.detail', 'quản lý quy hoạch xây dựng, kiến trúc; hoạt động về', 'SAI_LINH_VUC', 'cao', 'Quy hoạch, kiến trúc là lĩnh vực của CMNV-09; vị trí này phụ trách văn hóa, thể thao, du lịch.'),
    ('II-22', 'process', 'lĩnh vực công thương', 'SAI_LINH_VUC', 'cao', 'Vị trí này phụ trách truyền thông và chuyển đổi số, không phải công thương.'),
    ('II-23', 'objective', 'đổi mới sáng tạo; tiêu chuẩn đo lường chất lượng', 'THIEU_NOI_DUNG', 'thấp', 'Tên vị trí có "sở hữu trí tuệ", đoạn này không có.'),
    ('II-28', 'objective', 'lĩnh vực quản lý nhà nước của phường', 'SAI_CAP_HANH_CHINH', 'cao', 'Đơn vị ban hành là xã, không phải phường.'),
    ('II-28', 'tasks.1.detail', 'lĩnh vực quản lý nhà nước của phường', 'SAI_CAP_HANH_CHINH', 'cao', 'Đơn vị ban hành là xã, không phải phường.'),
    ('II-29', 'objective', 'đồng thời thực hiện công tác thủ quỹ của cơ quan', 'CHONG_NHIEM_VU', 'trung bình', 'Đã có vị trí riêng là Cán sự thủ quỹ (trang 160).'),
    ('II-31', 'requirements.training', 'Có kinh nghiệm công tác phù hợp với vị trí việc làm.', 'SAI_O', 'trung bình', 'Mục Bồi dưỡng lại ghi yêu cầu về kinh nghiệm.'),
    ('I-02', 'authority.4.text', 'với bộ, ban, ngành ở trung ương và Ủy ban nhân dân các tỉnh, thành phố trực thuộc trung ương', 'SAI_CAP_HANH_CHINH', 'cao', 'Thẩm quyền của cấp tỉnh; LĐQL-01 ghi "Sở, ban, ngành tỉnh và các cơ quan chuyên môn".'),
    ('I-03', 'authority.4.text', 'với bộ, ban, ngành ở trung ương và Ủy ban nhân dân các tỉnh, thành phố trực thuộc trung ương', 'SAI_CAP_HANH_CHINH', 'cao', 'Thẩm quyền của cấp tỉnh; LĐQL-01 ghi "Sở, ban, ngành tỉnh và các cơ quan chuyên môn".'),
    ('I-04', 'tasks.1.detail', 'xã, thị trấn, ấp, khu phố', 'SAI_CAP_HANH_CHINH', 'trung bình', 'Không còn thị trấn trong mô hình chính quyền hai cấp; một xã cũng không quản lý thị trấn.'),
    ('I-04', 'relations.internal.0.coordinates', 'xã, thị trấn', 'SAI_CAP_HANH_CHINH', 'trung bình', 'Không còn thị trấn trong mô hình chính quyền hai cấp.'),
    ('I-04', 'relations.external.0.party', 'các xã, thị trấn, ấp, khu phố', 'SAI_CAP_HANH_CHINH', 'trung bình', 'Không còn thị trấn trong mô hình chính quyền hai cấp.'),
    ('I-05', 'tasks.1.criteria', 'Hoạt động của Ban Tiếp công dân thông suốt', 'SAI_LINH_VUC', 'cao', 'Vị trí này đứng đầu Trung tâm Phục vụ hành chính công, không phải Ban Tiếp công dân.'),
    ('I-05', 'tasks.1.criteria', 'đánh giá công chức Ban Tiếp công dân', 'SAI_LINH_VUC', 'cao', 'Vị trí này đứng đầu Trung tâm Phục vụ hành chính công, không phải Ban Tiếp công dân.'),
    ('I-05', 'conditions.support', 'chỉ đạo, điều hành của phòng', 'SAI_DON_VI', 'trung bình', 'Đơn vị là Trung tâm, không phải phòng.'),
    ('I-05', 'requirements.other', 'chức năng, nhiệm vụ của Phòng', 'SAI_DON_VI', 'trung bình', 'Đơn vị là Trung tâm, không phải phòng.'),
    ('I-05', 'requirements.other', 'lĩnh vực chuyên môn của Phòng', 'SAI_DON_VI', 'trung bình', 'Đơn vị là Trung tâm, không phải phòng.'),
    ('I-05', 'requirements.other', 'lĩnh vực công tác của Phòng', 'SAI_DON_VI', 'trung bình', 'Đơn vị là Trung tâm, không phải phòng.'),
    ('I-05', 'requirements.other', 'nhiệm vụ công tác của Phòng', 'SAI_DON_VI', 'trung bình', 'Đơn vị là Trung tâm, không phải phòng.'),
    ('I-06', 'tasks.1.criteria', 'Hoạt động của Ban Tiếp công dân thông suốt', 'SAI_LINH_VUC', 'cao', 'Vị trí này thuộc Trung tâm Phục vụ hành chính công, không phải Ban Tiếp công dân.'),
]

RULES = {
    'MA_TRUNG': 'Mã bị trùng', 'CAP_DO_TRONG': 'Cấp độ để trống', 'CAP_DO_SAI_DANG': 'Cấp độ sai dạng', 'CAP_DO_O_GOP': 'Cấp độ nằm trong ô gộp', 'KHUNG_GIONG_NHAU': 'Khung năng lực giống nhau',
    'NHAY_SO': 'Nhảy số thứ tự', 'CHUA_DIEN': 'Chỗ chưa điền', 'GHI_CHU_BIEU_MAU': 'Sót ghi chú của biểu mẫu', 'CHINH_TA': 'Chính tả, lặp từ',
    'SAI_LINH_VUC': 'Nội dung của lĩnh vực khác', 'SAI_CAP_HANH_CHINH': 'Sai cấp hành chính', 'SAI_DON_VI': 'Sai tên đơn vị', 'CO_QUAN_CU': 'Cơ quan không còn', 'QUAN_HE_NGUOC': 'Quan hệ quản lý chưa rõ',
    'CHONG_NHIEM_VU': 'Chồng nhiệm vụ', 'SAI_O': 'Nội dung nằm sai mục', 'THIEU_NOI_DUNG': 'Thiếu so với tên vị trí',
}
SEVERITIES = ['cao', 'trung bình', 'thấp']
REVIEWABLE = ('code', 'title', 'rank', 'process', 'objective', 'tasks', 'relations', 'authority', 'conditions', 'requirements', 'competencies')


def fields(value, path=''):
    """Mọi trường chữ được phép rà soát, dạng (đường dẫn, nội dung). Năng lực gọi bằng mã, danh sách gọi bằng thứ tự từ 0."""
    if path == '':
        for key in REVIEWABLE:
            yield from fields(value[key], key)
    elif path == 'competencies':
        for item in value:
            yield f"competencies.{item['code']}.raw_level", item['raw_level']
    elif isinstance(value, dict):
        for key, item in value.items():
            if key != 'page':
                yield from fields(item, f'{path}.{key}')
    elif isinstance(value, list):
        for i, item in enumerate(value):
            yield from fields(item, f'{path}.{i}')
    else:
        yield path, value


def page_of(position, path):
    parts = path.split('.')
    if parts[0] in ('tasks', 'authority'):
        return position[parts[0]][int(parts[1])]['page']
    if parts[0] == 'competencies' and len(parts) > 1:
        return next(c['page'] for c in position['competencies'] if c['code'] == parts[1])
    return '{}-{}'.format(*position['source']['pages'])


def lint(positions):
    found = []

    def add(ids, path, rule, severity, note, text='', hint=''):
        first = next(p for p in positions if p['id'] == ids[0])
        key = hashlib.sha1('|'.join([','.join(ids), path, rule, text]).encode()).hexdigest()[:8]
        page = page_of(first, path) if len(ids) == 1 else 'nhiều trang'
        found.append({'ma_loi': key, 'ids': ids, 'truong': path, 'trang': page, 'loai': rule, 'muc_do': severity, 'noi_dung_goc': text, 'nhan_xet': note, 'goi_y': hint})

    numbers = {g: sorted(int(p['code'][-2:]) for p in positions if p['group'] == g) for g in ('LĐQL', 'CMNV')}
    missing = {g: [n for n in range(1, max(v) + 1) if n not in v] for g, v in numbers.items()}
    for p in positions:
        twins = [q for q in positions if q['code'] == p['code'] and q is not p]
        if twins:
            gap = missing[p['group']]
            order = int(p['id'][-2:])
            add([p['id']], 'code', 'MA_TRUNG', 'cao', f"Trùng mã với {', '.join(q['title'] + ' (trang ' + str(q['source']['pages'][0]) + ')' for q in twins)}. Dãy mã khuyết số: {', '.join(f'{n:02d}' for n in gap) or 'không'}.",
                p['code'], f"{p['code'][:-2]}{order:02d}" if order in gap else '')
        for name in ('tasks', 'authority'):
            top = [int(r['no']) for r in p[name] if r['no'].isdigit()]
            for before, after in zip(top, top[1:]):
                if after != before + 1:
                    row = next(i for i, r in enumerate(p[name]) if r['no'] == str(after))
                    add([p['id']], f'{name}.{row}.no', 'NHAY_SO', 'trung bình', f'Số thứ tự nhảy từ {before} sang {after}: thiếu một mục hay chỉ đánh nhầm số?', str(after))
        for c in p['competencies']:
            path = f"competencies.{c['code']}.raw_level"
            if not c['raw_level']:
                add([p['id']], path, 'CAP_DO_TRONG', 'cao', f"{c['raw_name']}: ô cấp độ trống. Ghi dạng \"2 đến 3\".")
            elif not re.fullmatch(r'[1-5]\s*-\s*[1-5]', c['raw_level']):
                add([p['id']], path, 'CAP_DO_SAI_DANG', 'thấp', f"{c['raw_name']}: thiếu dấu gạch nối giữa hai cấp độ.", c['raw_level'], '{level_min} đến {level_max}'.format(**c))
        for path, text in fields(p):
            for pattern, hint in TYPOS:
                for match in dict.fromkeys(m[0] for m in re.finditer(pattern, text)):
                    add([p['id']], path, 'CHINH_TA', 'thấp', 'Chính tả hoặc lặp từ.', match, hint)
            if re.fullmatch(r'[.…\s]+', text) and not path.endswith('.no'):
                add([p['id']], path, 'CHUA_DIEN', 'trung bình', 'Biểu mẫu còn để dấu chấm, chưa có nội dung.', text)
        if 'từ 1 đến 5)' in p['competency_level_title'] and not p['competency_level_title'].endswith('5)'):
            add([p['id']], 'competencies', 'GHI_CHU_BIEU_MAU', 'thấp', 'Tiêu đề cột cấp độ còn câu hướng dẫn: ' + p['competency_level_title'].split('5)')[1].strip())
        for line in p['outside_tables']:
            add([p['id']], 'objective', 'GHI_CHU_BIEU_MAU', 'thấp', 'Chữ của biểu mẫu nằm ngoài nội dung: ' + line['text'])

    level = lambda p, code: next(c for c in p['competencies'] if c['code'] == code)
    shared = [p['id'] for p in positions if p['group'] == 'CMNV' and level(p, 'NL-CHUNG-07')['merged_cell'] and level(p, 'NL-CHUNG-07')['raw_level']]
    add(shared, 'competencies.NL-CHUNG-07.raw_level', 'CAP_DO_O_GOP', 'cao',
        'Công nghệ thông tin và ngoại ngữ dùng chung một ô 2-3, số thường nằm ngang dòng công nghệ thông tin. Cần xác nhận mức này có áp dụng cho ngoại ngữ. Muốn khác thì SUA thành "1 đến 2", "2 đến 3"...', '2-3')
    profile = lambda p: tuple((c['code'], c['level_min'], c['level_max']) for c in p['competencies'] if c['code'] != 'NL-CHUNG-07')
    same = [p['id'] for p in positions if p['group'] == 'CMNV']
    if len({profile(p) for p in positions if p['group'] == 'CMNV'}) == 1:
        add(same, 'competencies', 'KHUNG_GIONG_NHAU', 'trung bình', f'{len(same)} vị trí chuyên môn có cùng 12 năng lực, cùng mức 2-3 (chưa tính ngoại ngữ), nên chưa phân biệt được yêu cầu theo lĩnh vực.')

    by_id = {p['id']: dict(fields(p)) for p in positions}
    for who, path, text, rule, severity, note in FINDINGS:
        if by_id[who].get(path, '').count(text) != 1:
            raise SystemExit(f'FINDINGS: đoạn trích không khớp đúng một chỗ ở {who} {path}: {text}\n→ {by_id[who].get(path)}')
        add([who], path, rule, severity, note, text)
    return sorted(found, key=lambda f: (SEVERITIES.index(f['muc_do']), len(f['ids']) == 1, f['ids'][0], f['truong']))


# ── Bảng rà soát CSV ───────────────────────────────────────────────────────────────────────────────────────────────

INFO = ['ma_loi', 'id_vi_tri', 'ma_vtvl', 'ten_vi_tri', 'trang', 'truong', 'noi_dung', 'muc_do', 'loai_loi', 'nhan_xet', 'noi_dung_goc', 'goi_y']
DECISION = ['quyet_dinh', 'noi_dung_moi', 'nguoi_duyet', 'ngay_duyet', 'can_cu']
LABELS = {
    'code': 'Mã vị trí', 'title': 'Tên vị trí', 'rank': 'Ngạch', 'process': 'Quy trình liên quan', 'objective': 'Mục 1. Mục tiêu', 'tasks': 'Mục 2. Nhiệm vụ', 'relations.internal': 'Mục 3.1. Bên trong',
    'relations.external': 'Mục 3.2. Bên ngoài', 'authority': 'Mục 4. Quyền hạn', 'conditions': 'Mục 5. Điều kiện', 'requirements': 'Mục 6. Yêu cầu', 'competencies': 'Mục 7. Năng lực',
    'no': 'số thứ tự', 'name': 'tên', 'detail': 'công việc cụ thể', 'output': 'kết quả đầu ra', 'criteria': 'tiêu chí', 'managed_by': 'được quản lý bởi', 'manages': 'quản lý trực tiếp', 'coordinates': 'phối hợp',
    'party': 'đơn vị', 'nature': 'bản chất quan hệ', 'text': 'nội dung', 'equipment_own': 'dùng riêng', 'equipment_shared': 'dùng chung', 'environment': 'môi trường', 'autonomy': 'tự chủ', 'support': 'hỗ trợ',
    'education': 'trình độ', 'training': 'bồi dưỡng', 'experience': 'kinh nghiệm', 'qualities': 'phẩm chất', 'other': 'yêu cầu khác', 'raw_level': 'cấp độ',
}


def label(path):
    parts = path.split('.')
    head = '.'.join(parts[:2]) if parts[0] == 'relations' else parts[0]
    names = {c[0]: c[2] for c in COMPETENCIES}
    rest = [LABELS.get(x) or names.get(x) or f'dòng {int(x) + 1}' for x in parts[len(head.split('.')):]]
    return ', '.join([LABELS[head], *rest])


def read_review():
    if not REVIEW.exists():
        return []
    text = REVIEW.read_text(encoding='utf-8-sig')
    delimiter = max(',;\t', key=text.split('\n', 1)[0].count)  # Excel tiếng Việt lưu bằng dấu chấm phẩy
    rows = list(csv.DictReader(text.splitlines(keepends=True), delimiter=delimiter))
    absent = [c for c in INFO + DECISION if rows and c not in rows[0]]
    if absent:
        raise SystemExit(f'{REVIEW.name} thiếu cột: {", ".join(absent)}')
    return [{c: (r[c] or '').strip() for c in INFO + DECISION} for r in rows if any((v or '').strip() for v in r.values() if isinstance(v, (str, type(None))))]


def write_review(issues, positions, old):
    by_id, kept = {p['id']: p for p in positions}, {r['ma_loi']: r for r in old if r['ma_loi']}
    rows = []
    for f in issues:
        one = by_id[f['ids'][0]] if len(f['ids']) == 1 else None
        row = {'ma_loi': f['ma_loi'], 'id_vi_tri': ' '.join(f['ids']), 'ma_vtvl': one['code'] if one else 'nhiều vị trí', 'ten_vi_tri': one['title'] if one else f"{len(f['ids'])} vị trí",
               'trang': f['trang'], 'truong': f['truong'], 'noi_dung': label(f['truong']), 'muc_do': f['muc_do'], 'loai_loi': RULES[f['loai']], 'nhan_xet': f['nhan_xet'],
               'noi_dung_goc': f['noi_dung_goc'].replace('-', ' đến ') if f['truong'].endswith('raw_level') else f['noi_dung_goc'], 'goi_y': f['goi_y']}
        row.update({c: kept.get(f['ma_loi'], {}).get(c, '') for c in DECISION})
        rows.append(row)
    known = {f['ma_loi'] for f in issues}
    rows += [r for r in old if not r['ma_loi'] or (r['ma_loi'] not in known and r['quyet_dinh'])]  # dòng tự thêm và quyết định cũ không bao giờ bị xóa
    with REVIEW.open('w', encoding='utf-8-sig', newline='') as handle:
        writer = csv.DictWriter(handle, INFO + DECISION)
        writer.writeheader()
        writer.writerows(rows)
    return rows


# ── Áp quyết định ──────────────────────────────────────────────────────────────────────────────────────────────────

def set_field(position, path, value):
    parts = path.split('.')
    if parts[0] == 'competencies':
        item = next(c for c in position['competencies'] if c['code'] == parts[1])
        low, high = parse_level(value)
        item.update(raw_level=f'{low}-{high}', level_min=low, level_max=high)
        return
    target = position
    for part in parts[:-1]:
        target = target[int(part)] if isinstance(target, list) else target[part]
    target[parts[-1]] = value


def parse_level(text):
    match = re.fullmatch(r'([1-5])(?:\s*(?:-|–|đến)\s*([1-5]))?', text.strip())
    if not match or int(match[2] or match[1]) < int(match[1]):
        raise ValueError(f'cấp độ "{text}" không hợp lệ, ghi dạng "2 đến 3" (Excel tự đổi "2-3" thành ngày tháng)')
    return int(match[1]), int(match[2] or match[1])


def parse_day(text):
    for pattern in (r'(?P<y>\d{4})-(?P<m>\d{1,2})-(?P<d>\d{1,2})', r'(?P<d>\d{1,2})/(?P<m>\d{1,2})/(?P<y>\d{4})'):
        if m := re.fullmatch(pattern, text):
            return date(int(m['y']), int(m['m']), int(m['d'])).isoformat()
    raise ValueError(f'ngày duyệt "{text}" không hợp lệ, ghi dạng 31/12/2026')


def apply(baseline, rows):
    """Trả về (bản chuẩn hóa, danh sách lỗi). Có lỗi thì không ghi gì."""
    positions, errors = json.loads(json.dumps(baseline['positions'])), []
    by_id, issues = {p['id']: p for p in positions}, {f['ma_loi']: f for f in baseline['issues']}
    for p in positions:
        p['overrides'] = []
    decided = set()
    for number, row in enumerate(rows, start=2):
        choice = unicodedata.normalize('NFD', row['quyet_dinh']).encode('ascii', 'ignore').decode().upper()
        if not choice:
            if row['noi_dung_moi']:
                errors.append(f'Dòng {number}: có nội dung mới nhưng chưa ghi quyết định SUA.')
            continue
        try:
            if choice not in ('GIU', 'SUA'):
                raise ValueError(f'quyết định "{row["quyet_dinh"]}" không hợp lệ, chỉ nhận GIU hoặc SUA')
            if not row['nguoi_duyet']:
                raise ValueError('thiếu người duyệt')
            day, issue = parse_day(row['ngay_duyet']), issues.get(row['ma_loi'])
            if row['ma_loi'] and not issue:
                raise ValueError(f'mã lỗi {row["ma_loi"]} không còn trong bản gốc, kiểm tra lại quyết định này')
            ids = issue['ids'] if issue else row['id_vi_tri'].split()
            path, old = (issue['truong'], issue['noi_dung_goc']) if issue else (row['truong'], row['noi_dung_goc'])
            if choice == 'SUA':
                new = row['noi_dung_moi'] or (issue or {}).get('goi_y', '')
                if not new:
                    raise ValueError('SUA nhưng không có nội dung mới')
                for who in ids:
                    if who not in by_id:
                        raise ValueError(f'không có vị trí {who}')
                    now = dict(fields(by_id[who]))
                    if path not in now:
                        raise ValueError(f'trường "{path}" không sửa trực tiếp được; thêm dòng mới với trường cụ thể')
                    if path.startswith('competencies.'):
                        value = new
                    elif old:
                        if now[path].count(old) < 1:
                            raise ValueError(f'không thấy "{old}" trong {who} {path}')
                        value = now[path].replace(old, new)
                    elif now[path]:
                        raise ValueError('ghi rõ đoạn cần thay ở cột noi_dung_goc')
                    else:
                        value = new
                    set_field(by_id[who], path, value)
                    by_id[who]['overrides'].append({'field': path, 'from': now[path], 'to': dict(fields(by_id[who]))[path], 'issue': row['ma_loi'] or None, 'approved_by': row['nguoi_duyet'], 'approved_on': day, 'basis': row['can_cu'] or None})
            if issue:
                decided.add(row['ma_loi'])
        except ValueError as error:
            errors.append(f'Dòng {number}: {error}.')
    for p in positions:
        mine = [f for f in baseline['issues'] if p['id'] in f['ids']]
        p['open_issues'] = [f['ma_loi'] for f in mine if f['ma_loi'] not in decided]
        p['review_status'] = 'cho_ra_soat' if p['open_issues'] else 'da_ra_soat'
    waiting = [f | {'noi_dung': label(f['truong']), 'ten_loai': RULES[f['loai']]} for f in baseline['issues'] if f['ma_loi'] not in decided]
    codes = Counter(p['code'] for p in positions)
    repeated = [c for c, n in codes.items() if n > 1]
    ready = not repeated and all(p['review_status'] == 'da_ra_soat' for p in positions)
    return {'document': baseline['document'], 'ready': ready, 'duplicate_codes': repeated, 'competencies': baseline['competencies'], 'positions': positions, 'issues': waiting}, errors


# ── Lệnh ───────────────────────────────────────────────────────────────────────────────────────────────────────────

def save(path, data):
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')


def command_extract(_):
    old = read_review()
    data = extract()
    data['issues'] = lint(data['positions'])
    OUT.mkdir(parents=True, exist_ok=True)
    save(BASELINE, data)
    rows = write_review(data['issues'], data['positions'], old)
    count = Counter(f['muc_do'] for f in data['issues'])
    print(f"{len(data['positions'])} vị trí, {len(data['issues'])} điểm cần rà soát ({', '.join(f'{count[s]} mức {s}' for s in SEVERITIES)}).")
    print(f"Đã giữ {sum(1 for r in rows if r['quyet_dinh'])} quyết định có sẵn. Ghi vào {OUT.relative_to(ROOT)}/")


def command_apply(_):
    if not BASELINE.exists() or not REVIEW.exists():
        raise SystemExit('Chưa có bản gốc hoặc bảng rà soát. Chạy "trich" trước.')
    result, errors = apply(json.loads(BASELINE.read_text(encoding='utf-8')), read_review())
    if errors:
        raise SystemExit('\n'.join(errors) + f'\nChưa ghi gì. Sửa {REVIEW.name} rồi chạy lại.')
    save(STANDARD, result)
    done = sum(p['review_status'] == 'da_ra_soat' for p in result['positions'])
    print(f"{done}/{len(result['positions'])} vị trí đã rà soát xong, {sum(len(p['overrides']) for p in result['positions'])} chỗ đã sửa.")
    print('Sẵn sàng nạp.' if result['ready'] else 'CHƯA sẵn sàng nạp' + (f"; còn trùng mã: {', '.join(result['duplicate_codes'])}." if result['duplicate_codes'] else '.'))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(required=True)
    commands.add_parser('trich', help='đọc PDF, ghi bản gốc và bảng rà soát').set_defaults(run=command_extract)
    commands.add_parser('ap-dung', help='áp quyết định trong bảng rà soát').set_defaults(run=command_apply)
    arguments = parser.parse_args()
    arguments.run(arguments)
