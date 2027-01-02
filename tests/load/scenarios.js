// k6: mỗi kịch bản một lần chạy, chọn bằng -e SCENARIO=carry|confirm|summaries|close|views. Xem README.md.
import http from 'k6/http';
import { check, sleep, fail } from 'k6';
import { Trend, Rate } from 'k6/metrics';

const BASE  = __ENV.BASE || 'http://127.0.0.1:8090';
const PASS  = __ENV.LOAD_PASSWORD;
const UNITS = Number(__ENV.UNITS || 150);
const SPREAD = Number(__ENV.SPREAD || 120); // giây: các đơn vị bấm rải đều trong khoảng này
const PERIOD = __ENV.PERIOD;
const action = new Trend('action', true);
const failed = new Rate('action_failed');

const once = (vus, exec) => ({ executor: 'per-vu-iterations', vus, iterations: 1, maxDuration: '10m', exec });
const look = (vus, duration) => ({ executor: 'constant-vus', vus, duration, exec: 'views', gracefulStop: '30s' });
const plans = {
    carry:     { carry: once(UNITS, 'carry') },
    confirm:   { confirm: once(UNITS, 'confirm') },
    summaries: { summaries: once(Math.min(UNITS, 50), 'summaries') },
    close:     { close: once(1, 'close'), views: { ...look(20, '45s') } },
    views:     { views: look(50, __ENV.DURATION || '60s') },
};

export const options = {
    noCookiesReset: true, // người xem đăng nhập một lần rồi mở nhiều trang
    scenarios: plans[__ENV.SCENARIO],
    summaryTrendStats: ['avg', 'med', 'p(95)', 'max', 'count'],
    thresholds: { action_failed: ['rate<0.001'], 'http_req_duration{kind:view}': ['p(95)<2000'] },
};

const token = (html) => (html.match(/name="csrf-token" content="([^"]+)"/) || html.match(/name="_token" value="([^"]+)"/) || [])[1];

function login(email) {
    const page = http.get(`${BASE}/login`);
    const done = http.post(`${BASE}/login`, { _token: token(page.body), email, password: PASS }, { redirects: 0 });
    if (done.status !== 302 || /\/login/.test(done.headers.Location || '')) fail(`không đăng nhập được ${email}: ${done.status}`);
}

/** Mở trang rồi bấm nút: đo riêng thời gian của thao tác; đúng khi được chuyển hướng về trang có câu báo thành công. */
function press(name, from, to, body, expected) {
    const page = http.get(from, { tags: { kind: 'form', name: `${name}: mở trang` } });
    const res  = http.post(to, { _token: token(page.body), ...body(page.body) }, { redirects: 0, timeout: '300s', tags: { kind: 'action', name } });
    action.add(res.timings.duration, { name });
    const after = res.status === 302 ? http.get(res.headers.Location, { tags: { kind: 'form', name: `${name}: kết quả` } }) : res;
    const ok    = res.status === 302 && expected.test(after.body);
    failed.add(!ok, { name });
    if (!ok) console.error(`${name} ${res.status}: ${((after.body || '').match(/alert-error[^>]*>([\s\S]{0,300})/) || [])[1] || (after.body || '').slice(0, 200)}`);

    return after.body;
}

const spread = () => sleep(((__VU - 1) / UNITS) * SPREAD);

export function carry() {
    spread();
    login(`tai-a${__VU}@load.test`);
    press('Chép kỳ trước', `${BASE}/dashboard/labor-profiles?period=${PERIOD}`, `${BASE}/dashboard/labor-profiles/carry`, () => ({ period_id: PERIOD }), /Đã chép 500 hồ sơ/);
}

export function confirm() {
    spread();
    login(`tai-b${__VU}@load.test`);
    press('Xác nhận hàng loạt', `${BASE}/dashboard/labor-profiles?period=${PERIOD}&confirmation=cho_xac_nhan`, `${BASE}/dashboard/labor-profiles/confirm`,
        () => ({ period_id: PERIOD, unit: __ENV.WARDS.split(',')[__VU - 1] }), /Đã xác nhận [1-9]\d* hồ sơ/);
}

export function summaries() {
    login(`tai-m${__VU}@load.test`);
    sleep(1);
    let made = '';
    press('Lập bản tổng hợp', `${BASE}/dashboard/gap-summaries`, `${BASE}/dashboard/gap-summaries`,
        (html) => ({ job_position_id: (html.match(/<option value="([0-9a-f-]{36})"/) || html.match(/name="job_position_id" value="([^"]+)"/) || [])[1] }), /(finalize|Chốt)/);
}

export function close() {
    login('business_admin@demo.test');
    sleep(5);
    const page = `${BASE}/dashboard/reporting-periods/${PERIOD}`;
    press('Gửi duyệt kỳ', page, `${page}/submit`, () => ({}), /Đã gửi duyệt/);
    http.cookieJar().clear(BASE);
    login('tai-x50@load.test');
    press('Chốt kỳ', page, `${page}/approve`, () => ({}), /đã được lưu cố định/);
}

let signedIn = false;
export function views() {
    if (!signedIn) {
        login(`tai-x${((__VU - 1) % 49) + 1}@load.test`);
        signedIn = true;
    }
    for (const [name, path] of [['Chỉ số', 'indicators'], ['Trang điều hành', 'executive-dashboard'], ['Cung – cầu', 'supply-demand']]) {
        const res = http.get(`${BASE}/dashboard/${path}?period=${__ENV.VIEW_PERIOD || PERIOD}`, { tags: { kind: 'view', name } });
        action.add(res.timings.duration, { name });
        failed.add(!check(res, { 'mở được': (r) => r.status === 200 && !r.url.endsWith('/login') }), { name });
        sleep(1 + Math.random() * 2);
    }
}

export function handleSummary(data) {
    if (!data.metrics.action) return { stdout: '\nKhông thao tác nào chạy được, xem lỗi phía trên.\n' };
    const t = data.metrics.action.values, pick = (v) => `${(v / 1000).toFixed(2)} s`;
    const view = data.metrics['http_req_duration{kind:view}']?.values;

    return { stdout: [
        `\n== ${__ENV.SCENARIO}: ${t.count} lượt, trung vị ${pick(t.med)}, p95 ${pick(t['p(95)'])}, lâu nhất ${pick(t.max)}, lỗi ${(data.metrics.action_failed.values.rate * 100).toFixed(2)}%`,
        view?.count ? `   trang xem: trung vị ${pick(view.med)}, p95 ${pick(view['p(95)'])}, lâu nhất ${pick(view.max)}` : '',
        `   ${data.metrics.http_reqs.values.count} request, lỗi HTTP ${(data.metrics.http_req_failed.values.rate * 100).toFixed(2)}%\n`].join('\n') };
}
