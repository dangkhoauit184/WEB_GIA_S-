'use strict';
window.StaffUI = (() => {
  const prefix = '/api/academic/academic-affairs';
  const searchState = {};
  let templates;
  function can(feature, action = 'view') {
    return Admin.user?.role === 'ADMIN' || Admin.user?.permissions.some(row => row.functionName === feature && row[action]);
  }
  async function view(name) {
    if (!templates) {
      const response = await fetch('/admin-assets/academic-affairs.html');
      if (!response.ok) throw new Error('Không tải được giao diện Giáo vụ.');
      templates = new DOMParser().parseFromString(await response.text(), 'text/html');
    }
    return templates.getElementById(`view-${name}`).innerHTML;
  }
  function register(name, title, load, bind) {
    Admin.register(name, async () => {
      const [html, data] = await Promise.all([view(name), load()]);
      return { title, html, bind:() => bind(data) };
    });
  }
  function rows(id, columns, data, empty = 'Chưa có dữ liệu.') {
    const body = Admin.$(id);
    if (!body) return;
    if (data.length) {
      body.innerHTML = data.join('');
      return;
    }
    const q = (searchState[id] || '').trim();
    if (q) {
      body.innerHTML = `<tr><td colspan="${columns}" class="admin-empty">Không tìm thấy kết quả khớp với từ khóa "<b>${Admin.esc(q)}</b>". <button type="button" class="btn sm" data-clear-search="${Admin.esc(id)}" style="margin-left:8px">Xóa bộ lọc</button></td></tr>`;
    } else {
      body.innerHTML = `<tr><td colspan="${columns}" class="admin-empty">${Admin.esc(empty)}</td></tr>`;
    }
  }
  function getSearch(id) {
    return (searchState[id] || '').trim();
  }
  function setSearch(id, value) {
    searchState[id] = String(value || '').trim();
  }
  async function lookups() {
    const [catalog, courses] = await Promise.all([Admin.api('/api/administration/catalog'), Admin.api(`${prefix}/courses`)]);
    return { ...catalog, courses };
  }
  function select(name, label, data, key = 'id', text = 'ten', required = false) {
    return { name, label, type:'select', required, options:[{value:'', label:'Chọn '+label.toLowerCase()}, ...data.map(row => ({ value:row[key], label:row[text] }))], nullable:!required };
  }
  function search(id, callback, options = {}) {
    const tbody = Admin.$(id);
    if (!tbody) return;
    const cols = options.columns || tbody.closest('table')?.querySelectorAll('thead th').length || 5;
    const placeholder = options.placeholder || 'Nhập mã, tên hoặc số điện thoại';
    const initial = getSearch(id);
    const container = document.createElement('form');
    container.className = 'staff-search';
    container.dataset.searchTarget = id;
    container.innerHTML = `<label>Tìm kiếm<input name="q" value="${Admin.esc(initial)}" placeholder="${Admin.esc(placeholder)}" maxlength="150"></label><button class="btn" type="submit">Tìm kiếm</button><button class="btn sm" type="button" data-search-reset ${initial ? '' : 'hidden'}>Xóa lọc</button>`;
    tbody.closest('.tw').before(container);
    const inputEl = container.querySelector('input[name="q"]');
    const submitBtn = container.querySelector('button[type="submit"]');
    const resetBtn = container.querySelector('[data-search-reset]');
    let reqVersion = 0;

    const executeSearch = async queryText => {
      const trimmed = String(queryText || '').trim();
      const version = ++reqVersion;
      setSearch(id, trimmed);
      inputEl.value = trimmed;
      resetBtn.hidden = !trimmed;
      const body = Admin.$(id);
      if (body) body.innerHTML = `<tr><td colspan="${cols}" class="admin-empty">Đang tải kết quả tìm kiếm…</td></tr>`;
      submitBtn.disabled = true;
      try {
        await callback(trimmed);
      } catch (error) {
        if (error && error.name === 'AbortError') return;
        if (version !== reqVersion) return;
        const targetBody = Admin.$(id);
        const msg = error?.message || 'Không tải được dữ liệu tìm kiếm.';
        if (targetBody) {
          targetBody.innerHTML = `<tr><td colspan="${cols}" class="admin-empty"><div class="form-error" role="alert" style="margin-bottom:8px">${Admin.esc(msg)}</div><div class="row" style="justify-content:center;gap:8px"><button type="button" class="btn sm p" data-retry-search="${Admin.esc(id)}">Thử lại</button>${trimmed ? `<button type="button" class="btn sm" data-clear-search="${Admin.esc(id)}">Xóa bộ lọc</button>` : ''}</div></td></tr>`;
        }
        Admin.notify(msg, true);
      } finally {
        if (submitBtn.isConnected) submitBtn.disabled = false;
      }
    };

    container.addEventListener('submit', event => {
      event.preventDefault();
      executeSearch(inputEl.value);
    });
    resetBtn.addEventListener('click', () => executeSearch(''));
    tbody.addEventListener('click', event => {
      const retry = event.target.closest(`[data-retry-search="${id}"]`);
      if (retry) { executeSearch(inputEl.value); return; }
      const clear = event.target.closest(`[data-clear-search="${id}"]`);
      if (clear) { executeSearch(''); }
    });
  }
  function print(title, html) {
    Admin.dialog(title, `<div class="dialog-body staff-print"><h2>EDUCENTER ERP</h2>${html}</div><div class="dialog-foot"><button type="button" class="btn p" data-act="print-window">In / Lưu PDF</button></div>`);
  }
  return { prefix, can, view, register, rows, getSearch, setSearch, lookups, select, search, print };
})();

StaffUI.register('staff-dash', 'Tổng quan công việc Giáo vụ', () => Admin.api(`${StaffUI.prefix}/dashboard`), data => {
  Admin.$('stNewReqCount').textContent = data.requests.total;
  Admin.$('stPendingLeaveCount').textContent = data.pendingLeave;
  Admin.$('stMakeupCount').textContent = data.makeups;
  Admin.$('stInvoiceCount').textContent = data.invoices.length;
  const tasks = [
    ...data.requests.items.slice(0, 6).map(row => ['Tuyển sinh', 'w', row.maYc + ' · ' + (row.tenHocVien || row.hoTenLienHe || 'Khách tư vấn'), 'Ghép GV', 'staff-intake']),
    ...data.leave.slice(0, 6).map(row => ['Đơn nghỉ', 'i', `#${row.id} · ${row.hoTen} · ${row.maLop}`, 'Duyệt đơn', 'staff-approve']),
    ...data.invoices.slice(0, 6).map(row => ['Hóa đơn', 'r', `${row.maHd} · ${row.tenHocVien} · ${row.trangThai === 'nhap' ? 'Chờ phát hành' : 'Còn ' + Admin.money(Number(row.phaiThu) - Number(row.daThu))}`, 'Xem HĐ', 'staff-billing'])
  ];
  Admin.$('staffTaskList').innerHTML = tasks.map(([badge, tone, label, button, screen]) => `<div class="item"><span>${Admin.tag(badge, tone)} ${Admin.esc(label)}</span><button type="button" class="btn sm p" data-nav="${Admin.esc(screen)}">${button}</button></div>`).join('') || '<div class="admin-empty">Chưa có công việc chờ xử lý.</div>';
  document.querySelectorAll('#staff-dash [data-nav]').forEach(button => {
    const target = button.dataset.nav || '';
    const feature = target === 'staff-billing' ? 'HocPhiThanhToan'
      : target === 'staff-intake' ? 'TiepNhanYeuCau'
      : target === 'staff-reports' ? 'BaoCaoThongKe'
      : 'VanHanhBuoiHoc';
    button.disabled = !StaffUI.can(feature);
    if (target === 'staff-reports' && !StaffUI.can('BaoCaoThongKe', 'view')) button.hidden = true;
  });
  window.ECSmartAlerts?.mount('staffSmartAlertsCard');
});

StaffUI.register('staff-schedule', 'Thời khóa biểu', async () => { currentPortal = 'staff'; await loadAdminCalendar(); }, () => renderSharedCalendar('staffCalContainer', 'staff'));

window.loadStaffNotifications = async () => {
  try {
    const rows = await Admin.api(`${StaffUI.prefix}/notifications`);
    const items = (rows || []).map(row => {
      const screen = row.doiTuongLoai === 'hoa_don' ? 'staff-billing'
        : (row.doiTuongLoai === 'ung_tuyen_ca' || row.doiTuongLoai === 'de_xuat_tuyen_ca') ? 'staff-recruitment'
        : row.loai === 'de_xuat' ? 'staff-intake'
        : row.loai === 'duyet_don' ? 'staff-approve'
        : 'staff-schedule';
      return {
        id: row.id,
        title: row.tieuDe,
        desc: row.noiDung || '',
        timestamp: row.createdAt,
        unread: !row.docLuc,
        attrs: `data-notif-id="${row.id}" data-act="read-staff-notif" data-id="${row.id}" data-screen="${screen}"`,
      };
    });
    Admin.$('notifList').innerHTML = window.ECNotif.renderGroupedHtml(items);
    window.syncNotifBadge();
  } catch (error) { Admin.notify(error.message, true); }
};
window.readStaffNotification = async (id, screen) => {
  try { await Admin.api(`${StaffUI.prefix}/notifications/${id}/read`, 'POST', {}); await loadStaffNotifications(); showS(screen); Admin.$('notifPanel').classList.remove('open'); }
  catch (error) { Admin.notify(error.message, true); }
};
Admin.actions({
  'read-staff-notif': el => window.readStaffNotification(Number(el.dataset.id), el.dataset.screen),
  'open-shift-recruitment-form': () => window.openShiftRecruitmentForm?.(),
});
if (document.body.dataset.portal === 'admissions') {
  window.markAllNotifsRead = async () => {
    try {
      const rows = await Admin.api(`${StaffUI.prefix}/notifications`);
      await Promise.all(rows.filter(row => !row.docLuc).map(row => Admin.api(`${StaffUI.prefix}/notifications/${row.id}/read`, 'POST', {})));
      await loadStaffNotifications();
    } catch (error) { Admin.notify(error.message, true); }
  };
}
