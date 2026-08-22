import re
import json
import os
import html

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
PROJECT_ROOT = os.path.dirname(SCRIPT_DIR)
INPUT_PATH = os.path.join(SCRIPT_DIR, "phan_2_mo_ta_nghe.txt")

# Bước 1: Đọc nội dung văn bản Phần II
try:
    with open(INPUT_PATH, "r", encoding="utf-8") as f:
        text = f.read()
except FileNotFoundError:
    print(f"Lỗi: Không tìm thấy file '{INPUT_PATH}'.")
    exit()

# File nguồn là HTML copy từ luatvietnam.vn — bóc tag + giải mã entity trước khi parse
raw_lines = text.split('\n')
lines = []
in_part_2 = False
for raw_line in raw_lines:
    clean_line = re.sub(r'<[^>]+>', '', raw_line)
    clean_line = html.unescape(clean_line)
    # Phần I chứa các mục đánh số riêng (VD: "1. Các khái niệm chung",
    # bảng tóm tắt "1. Lãnh đạo...") trùng định dạng tiêu đề mã nghề —
    # chỉ bắt đầu parse từ mốc "Phần II" để tránh lẫn dữ liệu.
    if not in_part_2:
        if clean_line.strip() == 'Phần II':
            in_part_2 = True
        continue
    lines.append(clean_line)
job_tasks = []
current_code = None
current_task_list = []
collecting_tasks = False

for line in lines:
    line = line.strip()
    if not line:
        continue
        
    # Nhận diện tiêu đề mã nghề — 2 dạng:
    #   "2111. Nhà vật lý học" / "232 - 2320. Giáo viên"  (cấp 2-5)
    #   "Nhóm 2. Nhà chuyên môn bậc cao"                  (cấp 1, 1 chữ số)
    match_code = re.match(r'^(\d{1,5})(?:\s*-\s*\d{3,5})?\.\s*(.*)$', line)
    if not match_code:
        match_code = re.match(r'^Nhóm\s+(\d+)\.\s*(.*)$', line)
    if match_code:
        # Lưu bản ghi cũ trước khi chuyển sang mã mới
        if current_code and current_task_list:
            job_tasks.append({
                "job_category_code": current_code,
                "tasks": current_task_list
            })
            
        current_code = match_code.group(1).strip()
        current_task_list = []
        collecting_tasks = False
        continue
        
    # Nhận diện khu vực liệt kê nhiệm vụ
    if "Nhiệm vụ chủ yếu gồm:" in line or "Nhiệm vụ chủ yếu gồm" in line:
        collecting_tasks = True
        
        # Nếu nhiệm vụ được viết lùi trên cùng 1 dòng thay vì xuống dòng gạch đầu dòng
        parts = line.split("gồm:")
        if len(parts) > 1 and parts[1].strip():
            tasks = [t.strip().capitalize() for t in parts[1].split(';') if t.strip()]
            current_task_list.extend(tasks)
            collecting_tasks = False 
        continue
        
    if collecting_tasks:
        # Điều kiện kết thúc lấy nhiệm vụ (Gặp các mục tiếp theo)
        if line.startswith('Ví dụ về') or line.startswith('Loại trừ:') or line.startswith('Ghi chú:'):
            collecting_tasks = False
            continue
            
        # Trích xuất từng gạch đầu dòng nhiệm vụ (Cắt bỏ dấu chấm phẩy ở đuôi)
        if line.startswith('-'):
            task = line[1:].strip().rstrip(';')
            if task:
                current_task_list.append(task)
                
        # Nếu là dòng text nối tiếp của nhiệm vụ bị rớt dòng
        elif not line.startswith('-') and len(line) > 10:
             if current_task_list:
                 current_task_list[-1] += " " + line.rstrip(';')
             else:
                 current_task_list.append(line.rstrip(';'))

# Đóng gói mã cuối cùng
if current_code and current_task_list:
    job_tasks.append({
        "job_category_code": current_code,
        "tasks": current_task_list
    })

# Xuất ra JSON — luôn ghi vào database/data/ ở gốc project, bất kể cwd khi chạy script
output_dir = os.path.join(PROJECT_ROOT, "database", "data")
os.makedirs(output_dir, exist_ok=True)
output_path = os.path.join(output_dir, "job_tasks.json")

with open(output_path, "w", encoding="utf-8") as f:
    json.dump(job_tasks, f, ensure_ascii=False, indent=2)

print(f"✅ Đã xuất thành công file {output_path} với {len(job_tasks)} nhóm nhiệm vụ.")