// Trang chỉ cần biến mọi select.ts-init thành ô chọn có tìm kiếm và input.fp-init thành ô chọn ngày. Nạp sau tom-select.js, flatpickr.js.
import { createTs, initAllTomSelects } from '@shared/tom-select-factory.js';

window.createTs = createTs; // trang dựng danh sách lựa chọn bằng Alpine
initAllTomSelects(document);
window.initAllDatePickers?.();
