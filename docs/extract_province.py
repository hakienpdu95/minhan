import re
import json
from bs4 import BeautifulSoup

# Đọc nội dung HTML
with open('danh-muc-va-ma-so-cac-don-vi-hanh-chinh.html', 'r', encoding='utf-8') as f:
    soup = BeautifulSoup(f, 'html.parser')

provinces = []
wards = []

# 1. Xử lý bảng Tỉnh/Thành phố (Phụ lục I)
tables = soup.find_all('table')
if len(tables) > 0:
    province_table = tables[0]
    for row in province_table.find_all('tr')[1:]:
        cols = row.find_all('td')
        if len(cols) >= 3:
            # Lọc bỏ mọi ký tự không phải là số (dấu chấm, phẩy, khoảng trắng...)
            code = re.sub(r'\D', '', cols[1].text.strip())
            full_name = cols[2].text.strip()
            
            if not code: continue

            place_type = "thanh-pho" if full_name.lower().startswith("thành phố") else "tinh"
            # Cắt chữ Thành phố / Tỉnh bằng Regex cho chính xác
            short_name = re.sub(r'^(Thành phố|Tỉnh)\s+', '', full_name, flags=re.IGNORECASE).strip()

            provinces.append({
                "province_code": code,
                "name": full_name,
                "short_name": short_name,
                "place_type": place_type,
                "country": "VN",
                "is_active": True
            })

# 2. Xử lý bảng Phường/Xã (Phụ lục II)
current_province_code = None

for element in soup.find_all(['p', 'table']):
    if element.name == 'p':
        text = element.text.strip()
        # Tìm tiêu đề Tỉnh để lấy province_code
        match = re.match(r'^(\d{2})\.\s+(.+)$', text)
        if match:
            current_province_code = match.group(1)
            
    elif element.name == 'table' and current_province_code:
        for row in element.find_all('tr')[1:]:
            cols = row.find_all('td')
            if len(cols) >= 2:
                # Trích xuất và loại bỏ mọi ký tự lạ khỏi mã phường/xã
                raw_code = cols[0].text.strip()
                w_code = re.sub(r'\D', '', raw_code)
                
                # Sạch hóa tên (xóa khoảng trắng kép)
                w_name = re.sub(r'\s+', ' ', cols[1].text.strip())
                
                if not w_code or not w_name: continue

                w_type = "xa"
                name_lower = w_name.lower()
                
                # Bắt luôn cả trường hợp gõ sai chính tả "Phượng"
                if name_lower.startswith("phường") or name_lower.startswith("phượng"): 
                    w_type = "phuong"
                    # Sửa lỗi chính tả text "Phượng" -> "Phường" luôn cho DB sạch
                    w_name = re.sub(r'^Phượng\s+', 'Phường ', w_name, flags=re.IGNORECASE)
                elif name_lower.startswith("đặc khu"): 
                    w_type = "dac-khu"

                wards.append({
                    "ward_code": w_code,
                    "name": w_name,
                    "place_type": w_type,
                    "province_code": current_province_code,
                    "is_active": True
                })

# Xuất ra JSON
with open('provinces.json', 'w', encoding='utf-8') as f:
    json.dump(provinces, f, ensure_ascii=False, indent=2)

with open('wards.json', 'w', encoding='utf-8') as f:
    json.dump(wards, f, ensure_ascii=False, indent=2)

# In tổng kết ra màn hình để đối chiếu
print(f"Đã trích xuất thành công:")
print(f"- {len(provinces)} Tỉnh/Thành phố")
print(f"- {len(wards)} Phường/Xã/Đặc khu")