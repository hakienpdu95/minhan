// Trang chỉ cần biến mọi select.ts-init thành ô chọn có tìm kiếm và input.fp-init thành ô chọn ngày. Nạp sau tom-select.js, flatpickr.js.
import { initAllTomSelects } from '@shared/tom-select-factory.js';

initAllTomSelects(document);
window.initAllDatePickers?.();
