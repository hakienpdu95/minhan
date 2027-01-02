@php
    // Chỉ hiện lý do do hệ thống viết bằng tiếng Việt; câu mặc định của thư viện thì thay bằng lời giải thích chung.
    $reason = isset($exception) ? trim($exception->getMessage()) : '';
    $reason = preg_match('/[À-ỹ]/u', $reason) ? $reason : null;
@endphp
@include('errors.layout', ['code' => 403, 'title' => 'Bạn không có quyền xem trang này', 'lines' => [
    $reason ?? 'Tài khoản của bạn chưa được giao việc này, hoặc dữ liệu thuộc một đơn vị khác.',
    'Nếu cần dùng, hãy nhờ người quản trị tài khoản của đơn vị kiểm tra lại vai trò của bạn.',
]])
