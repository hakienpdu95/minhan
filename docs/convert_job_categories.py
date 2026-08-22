import re
import json
import os

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

with open(os.path.join(BASE_DIR, "danhmucnghenghiepvietnam.html"), "r", encoding="utf-8") as f:
    html = f.read()

rows = re.findall(r'<tr[^>]*>(.*?)</tr>', html, re.DOTALL)

parsed_records = []
current_parent = {1: None, 2: None, 3: None, 4: None}
seen_codes = set()

for row in rows:
    tds = re.findall(r'<td[^>]*>(.*?)</td>', row, re.DOTALL)
    if len(tds) < 6:
        continue
    
    clean_tds = [re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', td)).strip() for td in tds]
    
    if "Cấp" in clean_tds[0] or "Tên gọi nghề nghiệp" in clean_tds[5]:
        continue
    
    c1, c2, c3, c4, c5, name = [c.replace(' ', '') for c in clean_tds[:5]] + [clean_tds[5]]
    if not name:
        continue
    
    codes = [c1, c2, c3, c4, c5]
    filled = [(i + 1, c) for i, c in enumerate(codes) if c]
    if not filled:
        continue

    # Một dòng có thể điền đồng thời nhiều cấp (VD Cấp 3+4+5 cùng 1 dòng khi một
    # nhóm chỉ có đúng 1 con) — phải đăng ký TẤT CẢ các cấp có mặt trong dòng đó,
    # không chỉ cấp sâu nhất, nếu không cấp trung gian sẽ bị bỏ sót và các dòng
    # sau tham chiếu current_parent[level] của cấp đó sẽ bị mồ côi.
    for level, code in filled:
        parent_code = current_parent[level - 1] if level > 1 else None

        if code not in seen_codes:
            parsed_records.append({
                "code": code,
                "parent_code": parent_code,
                "level_depth": level,
                "name": name
            })
            seen_codes.add(code)

        current_parent[level] = code
        for deeper in range(level + 1, 5):
            current_parent[deeper] = None

os.makedirs(os.path.join(BASE_DIR, "database", "data"), exist_ok=True)
with open(os.path.join(BASE_DIR, "database", "data", "job_categories.json"), "w", encoding="utf-8") as f:
    json.dump(parsed_records, f, ensure_ascii=False, indent=2)

print(f"Đã xuất thành công file database/data/job_categories.json với {len(parsed_records)} bản ghi.")