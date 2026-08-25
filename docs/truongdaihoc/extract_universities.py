import re
import json
from bs4 import BeautifulSoup

# Đọc nội dung HTML
with open('data.html', 'r', encoding='utf-8') as f:
    soup = BeautifulSoup(f, 'html.parser')

university_dict = {}

# Quét qua tất cả các bảng trong file HTML
for table in soup.find_all('table'):
    # Đọc dòng đầu tiên (thường là tiêu đề) để xác định vị trí cột
    rows = table.find_all('tr')
    if not rows: continue
    
    header_cols = rows[1].find_all('td') if len(rows) > 1 else [] # Tiêu đề ở HTML này thường nằm ở dòng index 1
    
    code_idx = -1
    name_idx = -1
    
    for idx, col in enumerate(header_cols):
        col_text = col.text.strip().upper()
        if 'MÃ' in col_text and code_idx == -1: code_idx = idx
        if 'TÊN TRƯỜNG' in col_text and name_idx == -1: name_idx = idx
        
    # Nếu không tìm thấy cột tiêu đề ở dòng index 1, thử lấy ở dòng đầu tiên
    if code_idx == -1 or name_idx == -1:
        header_cols = rows[0].find_all('td')
        for idx, col in enumerate(header_cols):
            col_text = col.text.strip().upper()
            if 'MÃ' in col_text and code_idx == -1: code_idx = idx
            if 'TÊN TRƯỜNG' in col_text and name_idx == -1: name_idx = idx

    # Nếu bảng không có định dạng mong muốn thì bỏ qua
    if code_idx == -1 or name_idx == -1:
        continue
        
    # Quét từng dòng dữ liệu trong bảng
    for row in rows:
        cols = row.find_all('td')
        if len(cols) > max(code_idx, name_idx):
            raw_code = cols[code_idx].text.strip()
            raw_name = cols[name_idx].text.strip()
            
            # Xóa khoảng trắng thừa, xóa từ "MÃ" hoặc "TÊN TRƯỜNG" bị dính vào dữ liệu (tránh quét lại header)
            code = re.sub(r'\s+', '', raw_code)
            name = re.sub(r'\s+', ' ', raw_name)
            
            # Bỏ qua các dòng trống, hoặc dòng chứa tiêu đề
            if not code or not name or code == 'MÃ' or code == 'Mãtrường' or name == 'TÊN TRƯỜNG':
                continue
                
            # Lưu vào dictionary để loại bỏ các trường bị lặp mã
            if code not in university_dict:
                university_dict[code] = {
                    "code": code,
                    "name": name,
                    "is_active": True
                }

# Chuyển Dictionary thành List
universities_list = list(university_dict.values())

# Xuất dữ liệu
output_file = 'universities_simple.json'
with open(output_file, 'w', encoding='utf-8') as f:
    json.dump(universities_list, f, ensure_ascii=False, indent=2)

print(f"✓ Đã trích xuất thành công {len(universities_list)} trường!")
print(f"✓ Dữ liệu được lưu tại '{output_file}'")