/* MES 表格统一分页（客户端）
 * 给每个数据表加一条分页标签：共 N 条 / 每页 10 条 / 上一页 页码 下一页。
 * - 已有 Laravel 服务端分页（.pagination）的表格自动跳过
 * - .gantt 甘特图、data-no-page 表格跳过
 * - 手机端由 responsive.js 保留横向滚动，不再转卡片，避免与服务端分页冲突
 */
(function () {
    'use strict';

    var DEFAULT_SIZE = 10;

    function pageSizeOf(table) {
        var n = parseInt(table.getAttribute('data-page-size') || '', 10);
        return n > 0 ? n : DEFAULT_SIZE;
    }

    function hasServerPager(table) {
        var scope = table.closest('.mes-card') || table.parentElement;
        if (!scope) return false;
        var pagers = scope.querySelectorAll('.pagination');
        for (var i = 0; i < pagers.length; i++) {
            // 忽略本脚本刚插入的分页，避免同一张卡片里的第二张表被误判
            if (pagers[i].closest('.mes-table-pager')) continue;
            return true;
        }
        return false;
    }

    function isPlaceholderRow(tr, colCount) {
        if (!tr.cells || tr.cells.length !== 1) return false;
        var cell = tr.cells[0];
        if (!cell.hasAttribute('colspan') || parseInt(cell.getAttribute('colspan'), 10) < Math.max(2, colCount)) return false;
        var text = (tr.textContent || '').replace(/\s+/g, '');
        return text.length > 0 && text.length < 80 && /暂无|没有|无数据|空|尚未|还没有/.test(text);
    }

    function collectRows(table) {
        var headerCols = table.tHead && table.tHead.rows.length ? table.tHead.rows[0].cells.length : 0;
        var rows = [];
        Array.prototype.forEach.call(table.tBodies, function (tbody) {
            Array.prototype.forEach.call(tbody.rows, function (tr) {
                if (tr.classList.contains('d-none')) return;
                if (isPlaceholderRow(tr, headerCols)) return;
                rows.push(tr);
            });
        });
        return rows;
    }

    function isDataTable(table) {
        if (table.dataset.mesPaged === '1') return false;
        if (table.hasAttribute('data-no-page') || table.hasAttribute('data-mes-no-page')) return false;
        if (table.classList.contains('gantt')) return false;
        if (!table.tHead || !table.tHead.rows.length) return false;
        if (!table.tBodies || !table.tBodies.length) return false;
        if (table.tHead.rows[0].cells.length < 2) return false;
        if (hasServerPager(table)) return false;
        return true;
    }

    function pageList(current, total) {
        if (total <= 7) {
            var all = [];
            for (var i = 1; i <= total; i++) all.push(i);
            return all;
        }
        var set = [1, total, current - 1, current, current + 1];
        set = set.filter(function (n) { return n >= 1 && n <= total; });
        set = set.filter(function (n, i, arr) { return arr.indexOf(n) === i; });
        set.sort(function (a, b) { return a - b; });

        var out = [];
        set.forEach(function (n, i) {
            if (i > 0 && n - set[i - 1] > 1) out.push('…');
            out.push(n);
        });
        return out;
    }

    function paginate(table) {
        if (!isDataTable(table)) return;
        var rows = collectRows(table);
        if (!rows.length) return;

        var size = pageSizeOf(table);
        var state = { page: 1, rows: rows, size: size };
        var pager = document.createElement('div');
        pager.className = 'mes-table-pager';
        pager.setAttribute('data-mes-pager', '1');

        var anchor = table.closest('.table-responsive') || table;
        anchor.insertAdjacentElement('afterend', pager);
        table.dataset.mesPaged = '1';

        function render() {
            var total = state.rows.length;
            var pages = Math.max(1, Math.ceil(total / state.size));
            if (state.page > pages) state.page = pages;
            if (state.page < 1) state.page = 1;

            var start = (state.page - 1) * state.size;
            var end = start + state.size;
            state.rows.forEach(function (tr, i) {
                tr.classList.toggle('mes-page-hide', i < start || i >= end);
            });

            var nums = pageList(state.page, pages).map(function (n) {
                if (n === '…') {
                    return '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                var active = n === state.page;
                return '<li class="page-item' + (active ? ' active' : '') + '">' +
                    '<button type="button" class="page-link" data-page="' + n + '"' +
                    (active ? ' aria-current="page"' : '') + '>' + n + '</button></li>';
            }).join('');

            pager.innerHTML =
                '<div class="mes-table-pager-info">共 <b>' + total + '</b> 条 · 每页 ' + state.size + ' 条</div>' +
                '<nav aria-label="表格分页">' +
                '<ul class="pagination pagination-sm mb-0">' +
                '<li class="page-item' + (state.page === 1 ? ' disabled' : '') + '">' +
                '<button type="button" class="page-link" data-page="' + (state.page - 1) + '" aria-label="上一页">‹</button></li>' +
                nums +
                '<li class="page-item' + (state.page === pages ? ' disabled' : '') + '">' +
                '<button type="button" class="page-link" data-page="' + (state.page + 1) + '" aria-label="下一页">›</button></li>' +
                '</ul></nav>';
        }

        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            var next = parseInt(btn.getAttribute('data-page'), 10);
            if (!next || next === state.page) return;
            state.page = next;
            render();
        });

        render();
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('table'), paginate);
    }

    window.MesTablePagination = { init: init };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
