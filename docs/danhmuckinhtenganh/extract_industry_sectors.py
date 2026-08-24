import re
import json
from bs4 import BeautifulSoup

# Đọc nội dung HTML chứa bảng ngành kinh tế
with open('data.html', 'r', encoding='utf-8') as f:
    soup = BeautifulSoup(f, 'html.parser')

sectors = []
seen_codes = set()
# Lưu vết mã cha gần nhất theo từng cấp độ
last_codes = {1: None, 2: None, 3: None, 4: None, 5: None}

for table in soup.find_all('table'):
    # Bỏ qua dòng tiêu đề đầu tiên
    for row in table.find_all('tr')[1:]:
        cols = row.find_all('td')
        if len(cols) < 6: continue
        
        # Tên ngành nằm ở cột thứ 6 (index 5)
        name = re.sub(r'\s+', ' ', cols[5].text.strip())
        
        # Duyệt qua 5 cột mã cấp độ (index 0 đến 4)
        for i in range(5):
            cell_text = cols[i].text.strip()
            if cell_text:
                level = i + 1
                code = cell_text
                
                parent_code = None
                if level > 1:
                    parent_code = last_codes[level - 1]
                
                # Tránh chèn trùng lặp do cấu trúc gộp dòng
                if code not in seen_codes:
                    sectors.append({
                        "code": code,
                        "name": name,
                        "level": level,
                        "parent_code": parent_code,
                        "is_active": True
                    })
                    seen_codes.add(code)
                
                # Cập nhật mã cha cho các cấp thấp hơn ở dòng sau
                last_codes[level] = code

# Xuất dữ liệu ra file JSON
output_file = 'industry_sectors.json'
with open(output_file, 'w', encoding='utf-8') as f:
    json.dump(sectors, f, ensure_ascii=False, indent=2)

print(f"✓ Đã trích xuất thành công {len(sectors)} mã ngành kinh tế!")
print(f"✓ Dữ liệu được lưu tại '{output_file}'")