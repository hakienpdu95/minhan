import re
import json
import os
from bs4 import BeautifulSoup

# Danh sách các file HTML cần xử lý nằm cùng thư mục
files_to_process = ['daihoc.html', 'thacsi.html', 'tiensi.html']
majors = []

for file_name in files_to_process:
    if not os.path.exists(file_name):
        print(f"⚠ Cảnh báo: Không tìm thấy file '{file_name}'. Bỏ qua...")
        continue
        
    print(f"Đang xử lý file: {file_name}...")
    with open(file_name, 'r', encoding='utf-8') as f:
        soup = BeautifulSoup(f, 'html.parser')

    # Quét qua toàn bộ các thẻ table trong file hiện tại
    for table in soup.find_all('table'):
        for row in table.find_all('tr'):
            cols = row.find_all('td')
            
            # Bảng danh mục luôn có 4 cột: Mã ngành, Tên ngành, Hiệu lực, Ghi chú
            if len(cols) >= 4:
                raw_code = cols[0].text.strip()
                
                # Chỉ giữ lại các ký tự số, loại bỏ \xa0 hoặc khoảng trắng thừa
                code = re.sub(r'\D', '', raw_code)
                
                # Bỏ qua các dòng tiêu đề (ví dụ dòng chứa text "Mã ngành")
                if not code or code == '':
                    continue
                    
                # Làm sạch dữ liệu các cột còn lại
                name = re.sub(r'\s+', ' ', cols[1].text.strip())
                effective_info = re.sub(r'\s+', ' ', cols[2].text.strip())
                note = re.sub(r'\s+', ' ', cols[3].text.strip())
                
                # Convert các chuỗi rỗng thành None (null trong DB)
                if effective_info == '' or effective_info.isspace(): effective_info = None
                if note == '' or note.isspace(): note = None

                # Phân loại trình độ dựa theo ký tự đầu tiên của mã
                education_level = 'bachelor'
                if code.startswith('8'):
                    education_level = 'master'
                elif code.startswith('9'):
                    education_level = 'doctorate'

                # Phân loại cấp độ ngành theo độ dài mã (3 số, 5 số, 7 số)
                major_level = 3
                if len(code) == 3:
                    major_level = 1
                elif len(code) == 5:
                    major_level = 2

                majors.append({
                    "code": code,
                    "name": name,
                    "education_level": education_level,
                    "major_level": major_level,
                    "effective_info": effective_info,
                    "note": note,
                    "is_active": True
                })

# Lọc trùng lặp (đề phòng HTML có dòng lặp lại)
unique_majors = {m['code']: m for m in majors}.values()
majors_list = list(unique_majors)

# Xuất ra file JSON
output_file = 'academic_majors.json'
with open(output_file, 'w', encoding='utf-8') as f:
    json.dump(majors_list, f, ensure_ascii=False, indent=2)

print(f"\n✓ Đã trích xuất thành công {len(majors_list)} bản ghi danh mục mã ngành từ 3 file!")
print(f"✓ Dữ liệu đã được gom chung và lưu vào file '{output_file}'")