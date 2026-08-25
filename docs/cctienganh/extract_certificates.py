import re
import json
import unicodedata
from bs4 import BeautifulSoup

def generate_code(language, cert_name):
    """Tạo mã code unique, an toàn cho Database từ Tên ngôn ngữ và Tên chứng chỉ"""
    text = f"{language} {cert_name}"
    # Chuyển tiếng Việt có dấu thành không dấu
    text = unicodedata.normalize('NFKD', text).encode('ASCII', 'ignore').decode('utf-8')
    # Thay thế các ký tự đặc biệt bằng dấu gạch dưới
    text = re.sub(r'[^a-zA-Z0-9]+', '_', text).strip('_').upper()
    return text[:45]

# Đọc nội dung HTML
with open('data.html', 'r', encoding='utf-8') as f:
    soup = BeautifulSoup(f, 'html.parser')

certificates = []
current_language = ""

# Quét các dòng trong bảng (bỏ qua dòng tiêu đề)
for row in soup.find_all('tr')[1:]:
    cols = row.find_all('td')
    if not cols: continue

    # Nếu dòng có 4 cột -> Bắt đầu một ngôn ngữ mới
    if len(cols) >= 3:
        current_language = re.sub(r'\s+', ' ', cols[1].text.strip())
        cert_cell = cols[2]
        issuer_cell = cols[3]
    # Nếu dòng có 2 cột -> Cùng ngôn ngữ với dòng trước đó (do rowspan)
    elif len(cols) == 2:
        cert_cell = cols[0]
        issuer_cell = cols[1]
    else:
        continue

    # Lấy thông tin đơn vị cấp
    issuing_authority = re.sub(r'\s+', ' ', issuer_cell.text.strip())

    # Xử lý trường hợp ngoại lệ: Ô chứng chỉ là hình ảnh (VD: Tiếng Nga)
    cert_raw_text = cert_cell.text.strip()
    if not cert_raw_text and cert_cell.find('img'):
        cert_raw_text = "Chứng chỉ Tiếng Nga TRKI (Theo quy định)"

    # Xử lý ngắt dòng: Thay thế thẻ <br> và <p> bằng ký tự \n để dễ cắt chuỗi
    for br in cert_cell.find_all("br"):
        br.replace_with("\n")
    for p in cert_cell.find_all("p"):
        p.append("\n")
    
    cert_raw_text = cert_cell.text.strip()
    
    # Tách từng chứng chỉ trong một ô
    lines = [line.strip() for line in cert_raw_text.split('\n') if line.strip()]

    for line in lines:
        # Xóa dấu gạch ngang đầu dòng nếu có
        line = re.sub(r'^-\s*', '', line).strip()
        if not line: continue

        # Dùng Regex để nhận diện phần "Yêu cầu tối thiểu" nằm ở cuối chuỗi
        # Bắt các định dạng: "450 điểm", "cấp độ 3", "Bậc 3", "Nghe: 275..."
        req_pattern = r'(\d+[.,]?\d*\s*điểm|cấp độ\s*[\w\d]+|đạt từ Bậc\s*\d+|Nghe:.*)$'
        match = re.search(req_pattern, line, re.IGNORECASE)
        
        if match:
            requirement = match.group(1).strip()
            cert_name = line[:match.start()].strip()
        else:
            cert_name = line
            requirement = "Đạt" # Mặc định nếu không ghi rõ điểm số

        code = generate_code(current_language, cert_name)

        certificates.append({
            "code": code,
            "language": current_language,
            "certificate_name": cert_name,
            "minimum_requirement": requirement,
            "issuing_authority": issuing_authority,
            "is_active": True
        })

# Xuất ra file JSON
output_file = 'foreign_language_certificates.json'
with open(output_file, 'w', encoding='utf-8') as f:
    json.dump(certificates, f, ensure_ascii=False, indent=2)

print(f"✓ Đã trích xuất thành công {len(certificates)} chứng chỉ ngoại ngữ!")