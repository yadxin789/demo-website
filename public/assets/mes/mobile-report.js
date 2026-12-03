/*
 * MES 移动报工（P1-09）
 *
 * 浏览器侧职责：
 *   1. 在线时直接 JSON 报工；断网/网络异常时把请求体写入 localStorage；
 *   2. 恢复联网、页面重新可见、用户手动点“同步”时按队列顺序补传；
 *   3. 每条报工带 client_ref，服务端唯一索引保证重放不重复累加。
 *
 * 不在业务事务里做“离线”：断网只影响提交入口，报工数据仍以服务端为准。
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.MesMobileReport = factory();
    }
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    const QUEUE_KEY = 'mes.mobile-report.queue.v1';
    const FAILED_KEY = 'mes.mobile-report.failed.v1';
    const LAST_KEY = 'mes.mobile-report.last.v1';
    const LIMIT = 100;
    const FAILED_LIMIT = 50;

    function makeClientRef() {
        const rand = (typeof crypto !== 'undefined' && crypto.randomUUID)
            ? crypto.randomUUID().replace(/-/g, '').slice(0, 12)
            : Math.random().toString(36).slice(2, 14);
        return 'mr-' + Date.now().toString(36) + '-' + rand;
    }

    function toNumber(value, fallback) {
        const n = Number(value);
        return Number.isFinite(n) ? n : (fallback || 0);
    }

    function fmtQty(value) {
        return String(Math.round(toNumber(value) * 1000) / 1000);
    }

    function readArray(storage, key) {
        if (!storage) {
            return [];
        }
        try {
            const raw = storage.getItem(key);
            const data = raw ? JSON.parse(raw) : [];
            return Array.isArray(data) ? data : [];
        } catch (e) {
            return [];
        }
    }

    function writeArray(storage, key, items) {
        if (!storage) {
            return;
        }
        try {
            storage.setItem(key, JSON.stringify(items));
        } catch (e) {
            // 隐私模式或配额满：保留内存态，页面仍能提示失败
        }
    }

    function isAllowedSubmitUrl(value) {
        if (typeof value !== 'string' || value === '') {
            return false;
        }
        try {
            const base = (typeof location !== 'undefined' && location.origin)
                ? location.origin
                : 'http://localhost';
            const url = new URL(value, base);
            return /^\/mes\/my-tasks\/[0-9]+\/report-json$/i.test(url.pathname)
                && (typeof location === 'undefined' || url.origin === location.origin);
        } catch (e) {
            return false;
        }
    }

    function createQueue(storage, key, limit) {
        const storeKey = key || QUEUE_KEY;
        const max = limit || LIMIT;

        function all() {
            return readArray(storage, storeKey).filter(function (item) {
                return item && typeof item.client_ref === 'string'
                    && typeof item.submit_url === 'string'
                    && item.payload && typeof item.payload === 'object';
            });
        }

        function save(items) {
            writeArray(storage, storeKey, items.slice(0, max));
            return all();
        }

        return {
            all: all,
            add: function (item) {
                const items = all();
                const idx = items.findIndex(function (x) {
                    return x.client_ref === item.client_ref;
                });
                if (idx >= 0) {
                    items[idx] = item;
                } else {
                    items.unshift(item);
                }
                return save(items);
            },
            remove: function (clientRef) {
                return save(all().filter(function (x) {
                    return x.client_ref !== clientRef;
                }));
            },
            clear: function () {
                return save([]);
            },
            count: function () {
                return all().length;
            },
            key: storeKey,
        };
    }

    function validateReportPayload(payload) {
        const errors = {};
        const ok = toNumber(payload.ok_qty);
        const ng = toNumber(payload.defect_qty);
        const minutes = toNumber(payload.minutes);

        if (ok < 0 || ng < 0) {
            errors.ok_qty = '合格数和不良数不能为负数。';
        }
        if (ok > 100000 || ng > 100000) {
            errors.ok_qty = '单次报工数量不能超过 100000。';
        }
        if (ok <= 0 && ng <= 0) {
            errors.ok_qty = '合格数和不良数不能都是 0，至少填一个。';
        }
        if (!payload.shift_id) {
            errors.shift_id = '请选择班次，离线报工也要带班次。';
        }
        if (minutes < 0 || minutes > 1440) {
            errors.minutes = '单次工时应在 0–1440 分钟之间。';
        }
        if (payload.remark && String(payload.remark).length > 200) {
            errors.remark = '备注最多 200 个字。';
        }
        if (payload.client_ref && !/^[A-Za-z0-9._-]{8,64}$/.test(payload.client_ref)) {
            errors.client_ref = '离线报工标识格式不正确。';
        }

        return {
            ok: Object.keys(errors).length === 0,
            errors: errors,
            first: errors[Object.keys(errors)[0]] || '',
        };
    }

    function buildPayload(form) {
        const fd = new FormData(form);
        return {
            ok_qty: toNumber(fd.get('ok_qty')),
            defect_qty: toNumber(fd.get('defect_qty')),
            minutes: Math.round(toNumber(fd.get('minutes'))),
            shift_id: fd.get('shift_id') ? Number(fd.get('shift_id')) : null,
            remark: String(fd.get('remark') || '').trim(),
            client_ref: makeClientRef(),
        };
    }

    function postJson(url, payload, csrf) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify(payload),
        });
    }

    function readJson(response) {
        return response.json().catch(function () {
            return null;
        });
    }

    function init(config) {
        if (!config || (config.page !== 'report' && config.page !== 'index')) {
            return;
        }

        const storage = (function () {
            try {
                return window.localStorage;
            } catch (e) {
                return null;
            }
        })();
        const queue = createQueue(storage, QUEUE_KEY);
        const failed = createQueue(storage, FAILED_KEY, FAILED_LIMIT);

        let flushing = false;
        let formBusy = false;
        let lastQueuedAt = 0;

        const form = document.querySelector('[data-mes-mobile-form]');
        const submitBtn = form ? form.querySelector('[data-mes-submit]') : null;
        const formError = document.querySelector('[data-mes-form-error]');
        const formSuccess = document.querySelector('[data-mes-form-success]');
        const connectivity = document.querySelectorAll('[data-mes-connectivity]');
        const counters = document.querySelectorAll('[data-mes-queue-count]');
        const banner = document.querySelector('[data-mes-offline-banner]');
        const toast = document.querySelector('[data-mes-toast]');

        function isOnline() {
            return typeof navigator === 'undefined' || navigator.onLine !== false;
        }

        function setConnectivity() {
            const online = isOnline();
            connectivity.forEach(function (el) {
                el.textContent = online ? '在线' : '离线';
                el.classList.toggle('is-offline', !online);
                el.setAttribute('title', online ? '可立即提交，断网会自动暂存' : '已断网，报工将暂存本机');
            });
            if (banner) {
                const pending = queue.count();
                if (!online) {
                    banner.hidden = false;
                    banner.className = 'mes-mobile-banner is-offline';
                    banner.textContent = pending > 0
                        ? '当前离线：已有 ' + pending + ' 笔报工暂存在本机，联网后自动补传。'
                        : '当前离线：现在提交的报工先暂存在本机，联网后自动补传。';
                } else if (pending > 0) {
                    banner.hidden = false;
                    banner.className = 'mes-mobile-banner is-pending';
                    banner.textContent = '有 ' + pending + ' 笔离线报工待同步，可点“立即同步”。';
                } else {
                    banner.hidden = true;
                }
            }
        }

        function setCounters() {
            const n = queue.count();
            counters.forEach(function (el) {
                el.textContent = String(n);
                el.classList.toggle('is-zero', n === 0);
            });
            setConnectivity();
            renderQueuePanel();
        }

        function showToast(message, type) {
            if (!toast) {
                return;
            }
            toast.textContent = message;
            toast.className = 'mes-mobile-toast is-show ' + (type === 'error' ? 'is-error' : 'is-ok');
            clearTimeout(showToast.timer);
            showToast.timer = setTimeout(function () {
                toast.classList.remove('is-show');
            }, 4200);
        }

        function setFormError(message) {
            if (!formError) {
                showToast(message, 'error');
                return;
            }
            formError.textContent = message;
            formError.hidden = !message;
        }

        function setFormSuccess(message) {
            if (!formSuccess) {
                showToast(message, 'ok');
                return;
            }
            formSuccess.textContent = message;
            formSuccess.hidden = false;
        }

        function setBusy(busy, label) {
            formBusy = busy;
            if (submitBtn) {
                submitBtn.disabled = busy;
                submitBtn.textContent = busy ? (label || '提交中…') : (submitBtn.dataset.label || '提交报工');
            }
        }

        function updateOperation(data) {
            if (!data || !data.operation) {
                return;
            }
            document.querySelectorAll('[data-mes-op-done]').forEach(function (el) {
                el.textContent = fmtQty(data.operation.done_qty);
            });
            document.querySelectorAll('[data-mes-op-remain]').forEach(function (el) {
                el.textContent = fmtQty(Math.max(0, data.operation.plan_qty - data.operation.done_qty));
            });
            document.querySelectorAll('[data-mes-op-status]').forEach(function (el) {
                el.textContent = data.operation.status === 'done' ? '已完成' : (data.operation.status === 'in_progress' ? '进行中' : '待开工');
            });
            const bar = document.querySelector('[data-mes-op-bar]');
            if (bar) {
                const pct = data.operation.plan_qty > 0
                    ? Math.min(100, Math.round(data.operation.done_qty / data.operation.plan_qty * 100))
                    : 0;
                bar.style.width = pct + '%';
                bar.style.background = pct >= 100 ? '#2f9e44' : '#f08c00';
            }
        }

        function queueItem(payload, message) {
            const item = {
                client_ref: payload.client_ref,
                operation_id: config.operation ? config.operation.id : null,
                op_label: config.operation ? config.operation.label : '',
                order_no: config.operation ? config.operation.order_no : '',
                submit_url: config.submitUrl,
                payload: payload,
                created_at: new Date().toISOString(),
                attempts: 0,
                last_error: null,
            };
            queue.add(item);
            setCounters();
            showToast(message || '网络不可用，这笔报工已暂存在本机，联网后自动同步。', 'ok');
        }

        async function submitOnline(payload) {
            const response = await postJson(config.submitUrl, payload, config.csrf);
            const data = await readJson(response);

            if (response.ok && data && data.ok) {
                queue.remove(payload.client_ref);
                setCounters();
                updateOperation(data);
                setFormError('');
                setFormSuccess(data.message + ' 正在返回任务列表…');
                showToast(data.message, 'ok');
                if (data.redirect_url) {
                    setTimeout(function () {
                        window.location.assign(data.redirect_url);
                    }, 900);
                }
                return true;
            }

            if (response.status === 422) {
                const errors = data && data.errors ? data.errors : {};
                setFormError(errors[Object.keys(errors)[0]] || (data && data.message) || '报工数据校验未通过。');
                return false;
            }

            if (response.status === 409) {
                setFormError((data && data.error && data.error.message) || '离线报工标识冲突，请刷新后重试。');
                return false;
            }

            if (response.status === 401 || response.status === 419 || response.redirected) {
                queueItem(payload, '登录状态已失效，报工已暂存本机。请重新登录后再同步。');
                setFormError('登录状态已失效，报工已暂存本机。');
                return false;
            }

            queueItem(payload, '服务暂时不可用（HTTP ' + response.status + '），报工已暂存本机。');
            return false;
        }

        async function flushQueue(options) {
            const opts = options || {};
            if (flushing || !isOnline() || queue.count() === 0) {
                if (!opts.silent) {
                    setCounters();
                    if (!isOnline()) {
                        showToast('当前离线，联网后才能同步。', 'error');
                    }
                }
                return;
            }

            flushing = true;
            const items = queue.all();
            let done = 0;

            for (let i = 0; i < items.length; i += 1) {
                const item = items[i];
                if (!isOnline()) {
                    break;
                }
                if (!isAllowedSubmitUrl(item.submit_url)) {
                    failed.add(Object.assign({}, item, {
                        failed_at: new Date().toISOString(),
                        error: '提交地址不在移动报工白名单',
                    }));
                    queue.remove(item.client_ref);
                    showToast('1 笔离线报工地址异常，已移出队列。', 'error');
                    continue;
                }

                try {
                    const response = await postJson(item.submit_url, item.payload, config.csrf);
                    const data = await readJson(response);

                    if (response.ok && data && data.ok) {
                        queue.remove(item.client_ref);
                        done += 1;
                        updateOperation(data);
                        continue;
                    }

                    if (response.status === 422 || response.status === 409 || response.status === 403 || response.status === 404) {
                        const message = (data && data.error && data.error.message)
                            || (data && data.message)
                            || ('HTTP ' + response.status);
                        failed.add(Object.assign({}, item, {
                            failed_at: new Date().toISOString(),
                            error: message,
                        }));
                        queue.remove(item.client_ref);
                        showToast('1 笔离线报工同步失败：' + message, 'error');
                        continue;
                    }

                    if (response.status === 401 || response.status === 419 || response.redirected) {
                        showToast('登录状态已失效，剩余队列保留在本机，重新登录后再同步。', 'error');
                        break;
                    }

                    item.attempts = toNumber(item.attempts) + 1;
                    item.last_error = 'HTTP ' + response.status;
                    queue.add(item);
                    showToast('服务暂时不可用，剩余 ' + queue.count() + ' 笔稍后重试。', 'error');
                    break;
                } catch (e) {
                    item.attempts = toNumber(item.attempts) + 1;
                    item.last_error = '网络不可用';
                    queue.add(item);
                    showToast('网络不可用，剩余 ' + queue.count() + ' 笔仍暂存在本机。', 'error');
                    break;
                }
            }

            flushing = false;
            setCounters();

            if (done > 0) {
                showToast('已同步 ' + done + ' 笔离线报工。', 'ok');
                if (config.page === 'index') {
                    const note = document.querySelector('[data-mes-sync-note]');
                    if (note) {
                        note.textContent = '已同步 ' + done + ' 笔，刷新页面可看最新进度。';
                        note.hidden = false;
                    }
                }
            }

            if (opts.silent && done === 0 && queue.count() === 0) {
                // 静默启动时没有队列，不打扰
            }
        }

        function openPanel(open) {
            const panel = document.querySelector('[data-mes-queue-panel]');
            const backdrop = document.querySelector('[data-mes-queue-backdrop]');
            if (!panel || !backdrop) {
                return;
            }
            panel.classList.toggle('is-open', open);
            panel.setAttribute('aria-hidden', open ? 'false' : 'true');
            backdrop.hidden = !open;
        }

        function escapeHtml(value) {
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function renderQueuePanel() {
            const pendingList = document.querySelector('[data-mes-queue-list]');
            const failedList = document.querySelector('[data-mes-failed-list]');
            const pendingWrap = document.querySelector('[data-mes-queue-pending-wrap]');
            const failedWrap = document.querySelector('[data-mes-queue-failed-wrap]');
            const pendingCount = document.querySelector('[data-mes-panel-pending]');
            const failedCount = document.querySelector('[data-mes-panel-failed]');

            const pending = queue.all();
            const failedItems = failed.all();

            if (pendingCount) {
                pendingCount.textContent = String(pending.length);
            }
            if (failedCount) {
                failedCount.textContent = String(failedItems.length);
            }
            if (pendingWrap) {
                pendingWrap.hidden = pending.length === 0;
            }
            if (failedWrap) {
                failedWrap.hidden = failedItems.length === 0;
            }
            const empty = document.querySelector('[data-mes-queue-empty]');
            if (empty) {
                empty.hidden = pending.length > 0 || failedItems.length > 0;
            }

            if (pendingList) {
                pendingList.innerHTML = pending.map(function (item) {
                    const p = item.payload || {};
                    return '<li class="mes-queue-item">'
                        + '<div class="mes-queue-main">'
                        + '<b>' + escapeHtml(item.op_label || ('工序 #' + item.operation_id)) + '</b>'
                        + '<span>' + escapeHtml(item.order_no || '') + ' · 合格 ' + fmtQty(p.ok_qty)
                        + ' / 不良 ' + fmtQty(p.defect_qty) + '</span>'
                        + '<time>' + escapeHtml(new Date(item.created_at).toLocaleString('zh-CN')) + '</time>'
                        + '</div>'
                        + '<button type="button" class="mes-queue-del" data-mes-queue-remove="' + escapeHtml(item.client_ref) + '">删除</button>'
                        + '</li>';
                }).join('');
            }

            if (failedList) {
                failedList.innerHTML = failedItems.map(function (item) {
                    const p = item.payload || {};
                    return '<li class="mes-queue-item is-failed">'
                        + '<div class="mes-queue-main">'
                        + '<b>' + escapeHtml(item.op_label || ('工序 #' + item.operation_id)) + '</b>'
                        + '<span>' + escapeHtml(item.error || '同步失败') + '</span>'
                        + '<time>' + escapeHtml(new Date(item.failed_at || item.created_at).toLocaleString('zh-CN')) + '</time>'
                        + '</div>'
                        + '<button type="button" class="mes-queue-del" data-mes-failed-remove="' + escapeHtml(item.client_ref) + '">移除</button>'
                        + '</li>';
                }).join('');
            }
        }

        function buildPanel() {
            if (document.querySelector('[data-mes-queue-panel]')) {
                return;
            }

            const backdrop = document.createElement('div');
            backdrop.className = 'mes-queue-backdrop';
            backdrop.hidden = true;
            backdrop.setAttribute('data-mes-queue-backdrop', '');

            const panel = document.createElement('aside');
            panel.className = 'mes-queue-panel';
            panel.setAttribute('data-mes-queue-panel', '');
            panel.setAttribute('aria-hidden', 'true');
            panel.innerHTML = ''
                + '<header class="mes-queue-head">'
                + '<div><b>离线报工队列</b><span>断网时暂存本机，联网后自动补传</span></div>'
                + '<button type="button" class="mes-queue-close" data-mes-queue-close aria-label="关闭">×</button>'
                + '</header>'
                + '<div class="mes-queue-summary">'
                + '<span class="mes-queue-pill">待同步 <b data-mes-panel-pending>0</b></span>'
                + '<span class="mes-queue-pill is-failed">失败 <b data-mes-panel-failed>0</b></span>'
                + '<button type="button" class="btn btn-sm btn-primary" data-mes-sync-now>立即同步</button>'
                + '</div>'
                + '<div class="mes-queue-section" data-mes-queue-pending-wrap hidden>'
                + '<div class="mes-queue-title">待同步</div>'
                + '<ul class="mes-queue-list" data-mes-queue-list></ul>'
                + '</div>'
                + '<div class="mes-queue-section" data-mes-queue-failed-wrap hidden>'
                + '<div class="mes-queue-title">同步失败 <button type="button" class="mes-queue-clear" data-mes-failed-clear>清空</button></div>'
                + '<ul class="mes-queue-list" data-mes-failed-list></ul>'
                + '</div>'
                + '<div class="mes-queue-empty" data-mes-queue-empty>还没有离线报工。</div>'
                + '<footer class="mes-queue-foot">离线只暂存在这台设备的浏览器里；换设备或清缓存前请先同步。</footer>';

            document.body.appendChild(backdrop);
            document.body.appendChild(panel);
        }

        // 页面级事件
        document.addEventListener('click', function (event) {
            const target = event.target;

            if (target.closest('[data-mes-queue-button]')) {
                openPanel(true);
                return;
            }
            if (target.closest('[data-mes-queue-close]') || target.closest('[data-mes-queue-backdrop]')) {
                openPanel(false);
                return;
            }
            if (target.closest('[data-mes-sync-now]')) {
                flushQueue({});
                return;
            }
            if (target.closest('[data-mes-queue-toggle-banner]')) {
                openPanel(true);
                return;
            }
            if (target.closest('[data-mes-failed-clear]')) {
                failed.clear();
                setCounters();
                return;
            }

            const removeRef = target.getAttribute && target.getAttribute('data-mes-queue-remove');
            if (removeRef) {
                queue.remove(removeRef);
                setCounters();
                showToast('已从本机队列删除这笔记账。', 'ok');
                return;
            }

            const failedRef = target.getAttribute && target.getAttribute('data-mes-failed-remove');
            if (failedRef) {
                failed.remove(failedRef);
                setCounters();
            }
        });

        window.addEventListener('online', function () {
            setConnectivity();
            flushQueue({});
        });
        window.addEventListener('offline', setConnectivity);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                setConnectivity();
                flushQueue({ silent: true });
            }
        });
        window.addEventListener('beforeunload', function (event) {
            if (queue.count() > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        // 表单
        if (form) {
            const remembered = (function () {
                try {
                    return JSON.parse(storage.getItem(LAST_KEY) || '{}');
                } catch (e) {
                    return {};
                }
            })();

            if (remembered.shift_id) {
                const shift = form.querySelector('[name="shift_id"]');
                if (shift && Array.from(shift.options).some(function (o) { return o.value === String(remembered.shift_id); })) {
                    shift.value = String(remembered.shift_id);
                }
            }
            if (remembered.minutes !== undefined) {
                const minutes = form.querySelector('[name="minutes"]');
                if (minutes && minutes.value === '60') {
                    minutes.value = String(remembered.minutes);
                }
            }

            // 数量快捷按钮：这是车间里最常改的字段
            form.querySelectorAll('[data-mes-qty]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const input = form.querySelector('[name="' + btn.dataset.mesQty + '"]');
                    if (!input) {
                        return;
                    }
                    const step = Number(btn.dataset.step || 0);
                    if (btn.dataset.fill === 'remain') {
                        input.value = String(Math.max(0, Number(btn.dataset.remain || 0)));
                    } else if (btn.dataset.fill === 'zero') {
                        input.value = '0';
                    } else {
                        input.value = String(Math.max(0, toNumber(input.value) + step));
                    }
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (formBusy) {
                    return;
                }
                if (!config.submitUrl) {
                    setFormError('报工入口未配置，请刷新页面。');
                    return;
                }

                setFormError('');
                if (formSuccess) {
                    formSuccess.hidden = true;
                }

                const payload = buildPayload(form);
                const check = validateReportPayload(payload);
                if (!check.ok) {
                    setFormError(check.first);
                    return;
                }

                try {
                    storage.setItem(LAST_KEY, JSON.stringify({
                        shift_id: payload.shift_id,
                        minutes: payload.minutes,
                    }));
                } catch (e) {
                    // 忽略
                }

                if (!isOnline()) {
                    if (Date.now() - lastQueuedAt < 1500) {
                        return;
                    }
                    lastQueuedAt = Date.now();
                    queueItem(payload);
                    return;
                }

                setBusy(true);
                try {
                    await submitOnline(payload);
                } catch (e) {
                    if (Date.now() - lastQueuedAt >= 1500) {
                        lastQueuedAt = Date.now();
                        queueItem(payload, '网络不可用，这笔报工已暂存在本机，联网后自动同步。');
                    }
                } finally {
                    setBusy(false);
                }
            });
        }

        buildPanel();
        setCounters();

        // report 页即使没有打开队列面板，也自动补传历史队列
        if (isOnline() && queue.count() > 0) {
            setTimeout(function () {
                flushQueue({ silent: true });
            }, 700);
        }
    }

    return {
        QUEUE_KEY: QUEUE_KEY,
        FAILED_KEY: FAILED_KEY,
        LIMIT: LIMIT,
        createQueue: createQueue,
        makeClientRef: makeClientRef,
        validateReportPayload: validateReportPayload,
        isAllowedSubmitUrl: isAllowedSubmitUrl,
        toNumber: toNumber,
        init: init,
    };
}));

// 浏览器里自动启动；配置由 Blade 在脚本前写入 window.MES_MOBILE_REPORT
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    (function () {
        function boot() {
            if (window.MES_MOBILE_REPORT) {
                window.MesMobileReport.init(window.MES_MOBILE_REPORT);
            }
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', boot);
        } else {
            boot();
        }
    }());
}
