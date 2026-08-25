import re
import json
from bs4 import BeautifulSoup

# Đọc nội dung HTML
with open('data.html', 'r', encoding='utf-8') as f:
    soup = BeautifulSoup(f, 'html.parser')

sectors = []
seen_codes = set()
# Biến lưu vết mã của các cấp độ trên các dòng trước đó
last_codes = {0: None, 1: None, 2: None, 3: None, 4: None, 5: None}

for table in soup.find_all('table'):
    # Bỏ qua dòng tiêu đề
    for row in table.find_all('tr')[1:]:
        cols = row.find_all('td')
        if len(cols) < 6: continue
        
        # Cột cuối cùng (index 5) là Tên Ngành
        name = re.sub(r'\s+', ' ', cols[5].text.strip())
        
        if not name or name == '':
            continue
            
        # Tìm tất cả các mã có mặt trên dòng này
        codes_in_row = []

        for i in range(5):
            cell_text = cols[i].text.strip()
            code = re.sub(r'\s+', '', cell_text)
            if code:
                # Cấp độ tương ứng với vị trí cột (Cột 1 -> Cấp 1...)
                codes_in_row.append((i + 1, code))
                
        if not codes_in_row:
            continue
            
        # 1. Cập nhật lịch sử mã để các dòng sau biết ai là cha
        for lvl, c in codes_in_row:
            last_codes[lvl] = c
            
        # 2. LOGIC CHỐNG TRÙNG LẶP:
        # Nếu dòng có nhiều mã (VD: có cả Cấp 4 và Cấp 5), ta chỉ trích xuất mã có Cấp độ cao nhất (chi tiết nhất)
        first_level, first_code = codes_in_row[0]
        last_level, last_code = codes_in_row[-1]
        
        # Parent của mã này sẽ là mã của Cấp liền kề trước Cấp đầu tiên trên dòng này
        parent_level = first_level - 1
        parent_code = last_codes[parent_level] if parent_level > 0 else None
        
        if last_code not in seen_codes:
            sectors.append({
                "code": last_code,
                "name": name,
                "level": last_level,
                "parent_code": parent_code,
                "is_active": True
            })
            seen_codes.add(last_code)

# Xuất dữ liệu
output_file = 'industry_sectors.json'
with open(output_file, 'w', encoding='utf-8') as f:
    json.dump(sectors, f, ensure_ascii=False, indent=2)

print(f"✓ Đã trích xuất thành công {len(sectors)} ngành!")
print("Cây dữ liệu đã được tối ưu hóa, triệt tiêu các node dư thừa.")