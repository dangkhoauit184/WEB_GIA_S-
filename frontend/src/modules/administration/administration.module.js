/* Administration shell. Feature modules register their own screens below. */
'use strict';
window.Admin = (() => {
  const screens = {};
  const admissionsPortal = document.body.dataset.portal === 'admissions';
  const defaultScreen = admissionsPortal ? 'staff-dash' : 'admin-dash';
  let token = null;
  let user = null;
  let renderVersion = 0;
  let screenController = null;
  let toastTimer;
  let pendingJump = null;
  let period = new Date().toLocaleDateString('sv-SE').slice(0, 7);
  const $ = id => document.getElementById(id);
  const isAbortError = error => Boolean(error && error.name === 'AbortError');
  const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' })[char]);
  const money = value => new Intl.NumberFormat('vi-VN', { style:'currency', currency:'VND', maximumFractionDigits:0 }).format(Number(value || 0));
  const date = value => window.ECDate ? window.ECDate.dateTime(value) : (value ? String(value).replace('T', ' ').slice(0, 19) : '—');
  const query = values => new URLSearchParams(Object.entries(values).filter(([,value]) => value !== '' && value != null)).toString();

  function clearNotify() {
    clearTimeout(toastTimer);
    const el = $('admin-toast');
    if (el) el.hidden = true;
  }

  function notify(message, error = false) {
    clearTimeout(toastTimer);
    $('admin-toast').textContent = message;
    $('admin-toast').classList.toggle('error', error);
    $('admin-toast').hidden = false;
    toastTimer = setTimeout(() => { $('admin-toast').hidden = true; }, 5500);
  }

  function reset(loggedOut = false) {
    token = null;
    user = null;
    renderVersion++;
    screenController?.abort();
    screenController = null;
    $('admin-workspace').hidden = true;
    $('admin-content').replaceChildren();
    document.querySelectorAll('.modal-ov.show').forEach(modal => modal.classList.remove('show'));
    if ($('admin-dialog').open) $('admin-dialog').close();
    if (loggedOut) AccessService.markLoggedOut();
    else AccessService.clearSession();
    window.location.replace(AppConfig.AUTH_PAGE + (loggedOut ? '?loggedOut=1' : ''));
  }

  async function api(path, method = 'GET', body, options = {}) {
    let response;
    const verb = String(method || 'GET').toUpperCase();
    const signal = options && 'signal' in options
      ? options.signal
      : (verb === 'GET' ? screenController?.signal : undefined);
    try {
      response = await fetch(path, {
        method: verb,
        credentials: 'same-origin',
        ...(signal ? { signal } : {}),
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          ...(body instanceof FormData ? {} : {'Content-Type':'application/json'}),
        },
        ...(body === undefined ? {} : { body:body instanceof FormData ? body : JSON.stringify(body) })
      });
    } catch (error) {
      if (isAbortError(error)) throw error;
      throw new Error('Không kết nối được máy chủ. Vui lòng kiểm tra kết nối rồi thử lại.');
    }
    const result = await response.json().catch(() => null);
    if (response.status === 401) {
      reset();
    }
    if (!response.ok || !result?.success) {
      const error = new Error(result?.message || 'Không xử lý được yêu cầu.');
      error.code = result?.code;
      error.status = response.status;
      throw error;
    }
    return result.data;
  }

  function heading(title, subtitle, actions = '') {
    return `<div class="pg-head"><div><h1>${esc(title)}</h1><p class="sub">${esc(subtitle)}</p></div><div class="row">${actions}</div></div>`;
  }

  function table(columns, rows, empty = 'Chưa có dữ liệu phù hợp.') {
    return `<div class="tw"><table><thead><tr>${columns.map(column => `<th>${esc(column.label)}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.map(row => `<tr>${columns.map(column => `<td>${column.render ? column.render(row) : esc(row[column.key] ?? '—')}</td>`).join('')}</tr>`).join('') : `<tr><td colspan="${columns.length}" class="admin-empty">${esc(empty)}</td></tr>`}</tbody></table></div>`;
  }

  function tag(text, style = '') { return `<span class="tag ${esc(style)}">${esc(text)}</span>`; }
  function button(label, action, id, style = '') { return `<button type="button" class="btn sm ${esc(style)}" data-action="${esc(action)}" data-id="${esc(id)}">${esc(label)}</button>`; }
  function kpi(label, value, sub, tone = '', primary = false) {
    return `<div class="ec-kpi ${primary ? 'primary' : ''} ${tone ? 'tone-' + esc(tone) : ''}"><span class="ec-kpi-l">${esc(label)}</span><b class="ec-kpi-v">${esc(value)}</b><span class="ec-kpi-s">${esc(sub)}</span></div>`;
  }
  function emptyRow(columns, message = 'Chưa có dữ liệu.') {
    return `<tr><td colspan="${columns}" class="admin-empty">${esc(message)}</td></tr>`;
  }
  const actionHandlers = {};
  function actions(map) { Object.assign(actionHandlers, map); }
  function options(rows, valueKey = 'id', labelKey = 'ten', selected = '') {
    return rows.map(row => `<option value="${esc(row[valueKey])}" ${String(row[valueKey]) === String(selected) ? 'selected' : ''}>${esc(row[labelKey])}</option>`).join('');
  }
  function pager(data) {
    const pages = Math.max(1, Math.ceil(data.total / data.perPage));
    return `<div class="admin-pager"><span>${data.total} kết quả · Trang ${data.page}/${pages}</span><div class="row"><button class="btn sm" data-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''}>Trước</button><button class="btn sm" data-page="${data.page + 1}" ${data.page >= pages ? 'disabled' : ''}>Sau</button></div></div>`;
  }
  function bindPager(callback) {
    document.querySelectorAll('[data-page]').forEach(button => button.addEventListener('click', () => callback(Number(button.dataset.page))));
  }
  async function busy(button, work) {
    if (button.disabled) return;
    button.disabled = true;
    try { await work(); } catch (error) { if (!isAbortError(error)) notify(error.message, true); }
    finally { button.disabled = false; }
  }

  function closeDialog() {
    if ($('admin-dialog').dataset.busy !== 'true') $('admin-dialog').close();
  }

  function dialog(title, html) {
    clearNotify();
    const element = $('admin-dialog');
    $('dialog-content').innerHTML = `<div class="dialog-head"><h2 id="dialog-title">${esc(title)}</h2><button class="btn sm" id="dialog-close" type="button" aria-label="Đóng">✕</button></div>${html}`;
    element.dataset.busy = 'false';
    $('dialog-close').addEventListener('click', closeDialog);
    if (!element.open) element.showModal();
  }

  function formDialog({ title, fields, submit = 'Lưu thay đổi', onSubmit }) {
    const controls = fields.map(field => {
      const attrs = `name="${esc(field.name)}" ${field.required ? 'required' : ''} ${field.disabled ? 'disabled' : ''}`;
      let control;
      if (field.type === 'summary') {
        return `<p>${esc(field.label)}</p>`;
      } else if (field.type === 'select') {
        control = `<select ${attrs}>${field.options.map(option => `<option value="${esc(option.value)}" ${String(option.value) === String(field.value ?? '') ? 'selected' : ''}>${esc(option.label)}</option>`).join('')}</select>`;
      } else if (field.type === 'textarea') {
        control = `<textarea ${attrs} rows="4" ${field.maxLength ? `maxlength="${field.maxLength}"` : ''}>${esc(field.value ?? '')}</textarea>`;
      } else {
        control = `<input ${attrs} type="${esc(field.type || 'text')}" value="${field.type === 'password' ? '' : esc(field.value ?? '')}" ${field.min != null ? `min="${field.min}"` : ''} ${field.max != null ? `max="${field.max}"` : ''} ${field.maxLength ? `maxlength="${field.maxLength}"` : ''} ${field.type === 'number' ? 'step="1"' : ''} ${field.type === 'password' ? 'autocomplete="new-password" minlength="6" maxlength="72"' : ''}>`;
      }
      return `<label>${esc(field.label)}${control}${field.help ? `<small>${esc(field.help)}</small>` : ''}</label>`;
    }).join('');
    dialog(title, `<form id="dialog-form"><div class="dialog-body">${controls}<p id="dialog-error" role="alert" class="form-error"></p></div><div class="dialog-foot"><button type="button" class="btn" id="dialog-cancel">Hủy</button><button class="btn p" id="dialog-submit">${esc(submit)}</button></div></form>`);
    $('dialog-cancel').addEventListener('click', closeDialog);
    $('dialog-form').addEventListener('submit', async event => {
      event.preventDefault();
      if ($('admin-dialog').dataset.busy === 'true') return;
      const data = Object.fromEntries(new FormData(event.target));
      for (const field of fields) {
        if (field.disabled) continue;
        if (field.type === 'number' && data[field.name] !== '') data[field.name] = Number(data[field.name]);
        if (field.nullable && data[field.name] === '') data[field.name] = null;
      }
      $('admin-dialog').dataset.busy = 'true';
      $('dialog-submit').disabled = true;
      $('dialog-error').textContent = '';
      try {
        await onSubmit(data);
        $('admin-dialog').close();
      } catch (error) {
        $('dialog-error').textContent = error.message;
        const fieldByCode = {
          COURSE_CODE_EXISTS: 'ma',
          SUBJECT_CODE_EXISTS: 'ma',
          CAMPUS_CODE_EXISTS: 'maCoSo',
          REGION_EXISTS: 'ten',
          USERNAME_EXISTS: 'username',
          EMAIL_EXISTS: 'email',
          PHONE_EXISTS: 'sdt',
        };
        const focusName = fieldByCode[error?.code];
        const targetField = focusName ? $('dialog-form')?.elements?.[focusName] : null;
        if (targetField) {
          targetField.setAttribute('aria-invalid', 'true');
          targetField.focus();
          targetField.select?.();
        }
      } finally {
        $('admin-dialog').dataset.busy = 'false';
        if ($('dialog-submit')) $('dialog-submit').disabled = false;
      }
    });
  }

  function confirmDialog(title, message, work, fields = []) {
    formDialog({ title, fields:[{ name:'summary', type:'summary', label:message, disabled:true }, ...fields], submit:'Xác nhận', onSubmit:work });
  }

  function formatPeriodLabel(ym) {
    const [y, m] = String(ym || period).split('-');
    return `Tháng ${Number(m || 1)} / ${y || '2026'}`;
  }

  function mountPeriodPicker(inputId = 'payrollMonth') {
    const input = $(inputId);
    const wrap = document.querySelector(`[data-period-picker="${inputId}"]`);
    if (!input || !wrap) return;
    if (!input.value) input.value = period;
    const renderTrigger = () => {
      const activeYm = input.value || period;
      wrap.innerHTML = `
        <button type="button" class="period-trigger" data-toggle-pop="1" aria-haspopup="dialog" aria-expanded="false">
          <span>${esc(formatPeriodLabel(activeYm))}</span>
          <svg class="svg-ico sm" style="color:var(--g500)" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </button>`;
      wrap.querySelector('[data-toggle-pop]')?.addEventListener('click', ev => {
        ev.stopPropagation();
        const trigger = ev.currentTarget;
        window.ECPicker?.openMonthMenu(trigger, input.value || period, nextYm => {
          if (!nextYm) return;
          input.value = nextYm;
          renderTrigger();
          window.changePayrollMonth?.(nextYm);
        }, false);
      });
    };
    renderTrigger();
  }

  document.addEventListener('click', ev => {
    document.querySelectorAll('.period-pop.open').forEach(pop => {
      if (!pop.closest('.period-picker')?.contains(ev.target)) pop.classList.remove('open');
    });
    const np = $('notifPanel');
    const bell = $('bellBtn');
    if (np && np.classList.contains('open') && !np.contains(ev.target) && (!bell || !bell.contains(ev.target))) {
      np.classList.remove('open');
    }
    const backdrop = ev.target.dataset?.backdropClose;
    if (backdrop && actionHandlers[backdrop]) {
      actionHandlers[backdrop](ev.target, ev);
      return;
    }
    const closeDlg = ev.target.closest('[data-close-dialog]');
    if (closeDlg) {
      $('admin-dialog')?.close();
      return;
    }
    const navEl = ev.target.closest('[data-nav]');
    if (navEl) {
      window.showS(navEl.dataset.nav);
      $('notifPanel')?.classList.remove('open');
      return;
    }
    const actEl = ev.target.closest('[data-act]');
    if (actEl) {
      const fn = actionHandlers[actEl.dataset.act];
      if (fn) fn(actEl, ev);
    }
  });
  document.addEventListener('change', ev => {
    const el = ev.target.closest('[data-on-change]');
    if (el && actionHandlers[el.dataset.onChange]) {
      actionHandlers[el.dataset.onChange](el, ev);
    }
  });
  document.addEventListener('input', ev => {
    const el = ev.target.closest('[data-on-input]');
    if (el && actionHandlers[el.dataset.onInput]) {
      actionHandlers[el.dataset.onInput](el, ev);
    }
  });
  document.addEventListener('submit', ev => {
    const form = ev.target.closest('[data-on-submit]');
    if (form && actionHandlers[form.dataset.onSubmit]) {
      actionHandlers[form.dataset.onSubmit](form, ev);
    }
  });

  function currentScreen() {
    const name = location.hash.replace(/^#\/?/, '').split('/').pop() || defaultScreen;
    return { dashboard:'admin-dash', courses:'admin-courses', catalog:'admin-catalog', settings:'admin-catalog', permissions:'admin-perms', audit:'admin-audit' }[name] || name;
  }
  async function render() {
    if (!user) return;
    const name = currentScreen();
    const handler = screens[name];
    if (!handler) { location.hash = `/${admissionsPortal ? 'staff' : 'admin'}/${defaultScreen}`; return; }
    screenController?.abort();
    screenController = new AbortController();
    const version = ++renderVersion;
    $('admin-content').innerHTML = '<div class="card admin-empty" role="status">Đang tải dữ liệu…</div>';
    document.querySelectorAll('[data-screen]').forEach(link => {
      link.classList.toggle('active', link.dataset.screen === name);
      link.classList.toggle('on', link.dataset.screen === name || name === 'accounts' && link.dataset.screen === 'admin-staff');
      if (link.dataset.screen === name) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
    });
    $('admin-sidebar').classList.remove('open');
    $('admin-menu').setAttribute('aria-expanded', 'false');
    try {
      const page = await handler();
      if (version !== renderVersion || !user) return;
      $('admin-page-title').textContent = page.title;
      document.title = `${page.title} · EduCenter`;
      $('admin-content').innerHTML = page.html;
      page.bind?.();
      document.querySelectorAll('[data-period-picker]').forEach(el => mountPeriodPicker(el.dataset.periodPicker));
      if (pendingJump && pendingJump.screen === name) {
        const jump = pendingJump;
        pendingJump = null;
        if (jump.searchKey && jump.searchQuery) {
          if (name === 'admin-courses' && jump.searchKey === 'acClassSearch') {
            document.querySelector('[data-ac-tab="classes"]')?.click();
            document.querySelector('#acClassPills [data-cf="all"]')?.click();
          } else if (name === 'admin-courses' && jump.searchKey === 'acEnrollSearch') {
            document.querySelector('[data-ac-tab="enrollments"]')?.click();
            document.querySelector('#acEnrollPills [data-ef="all"]')?.click();
          } else if (name === 'admin-payments' && jump.searchKey === 'apTxSearch') {
            document.querySelector('[data-pay-tab="tx"]')?.click();
            document.querySelector('#apTxPills [data-tf="all"]')?.click();
          } else if (name === 'staff-billing' && jump.searchKey === 'invSearch') {
            document.querySelector('#invFilterPills [data-if="all"]')?.click();
          } else if (name === 'staff-classes' && jump.searchKey === 'staffClassSearch') {
            document.querySelector('#staffClassPills [data-scf="all"]')?.click();
          }
          const inp = $(jump.searchKey);
          if (inp) {
            inp.value = jump.searchQuery;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            if (jump.searchKey === 'staffSearchInput') window.renderStaff?.();
          }
        }
        if (jump.tab) {
          document.querySelector(`[data-cat-tab="${jump.tab}"]`)?.click();
        }
        if (jump.scrollTo) {
          requestAnimationFrame(() => {
            const target = $(jump.scrollTo);
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
          });
        }
      }
    } catch (error) {
      if (isAbortError(error) || version !== renderVersion || !user) return;
      $('admin-content').innerHTML = `<div class="card"><h2>Không tải được dữ liệu</h2><p class="form-error" role="alert">${esc(error.message)}</p><button class="btn" id="admin-retry">Thử lại</button></div>`;
      $('admin-retry').addEventListener('click', render);
    }
  }

  function openWorkspace(account) {
    user = account;
    $('admin-login').hidden = true;
    $('admin-workspace').hidden = false;
    $('admin-name').textContent = account.hoTen;
    const roleLabel = account.role === 'ADMIN' ? 'Quản trị viên' : 'Giáo vụ / Điều phối';
    $('sRole').textContent = roleLabel;
    if ($('udRole')) $('udRole').textContent = roleLabel;
    if ($('udName')) $('udName').textContent = account.hoTen;
    if ($('admin-avatar')) $('admin-avatar').textContent = AccountUI.initial(account.hoTen);
    if ($('topDateText')) {
      const daysVi = ['Chủ Nhật','Thứ Hai','Thứ Ba','Thứ Tư','Thứ Năm','Thứ Sáu','Thứ Bảy'];
      const now = new Date();
      $('topDateText').textContent = `${daysVi[now.getDay()]}, ${String(now.getDate()).padStart(2, '0')}/${String(now.getMonth() + 1).padStart(2, '0')}/${now.getFullYear()}`;
    }
    render();
    if (admissionsPortal) window.loadStaffNotifications?.();
    else window.loadNotifications?.();
  }

  async function logout() {
    try { await api('/api/auth/logout', 'POST', {}); }
    catch { /* proceed to local sign-out */ }
    reset(true);
  }

  window.addEventListener('DOMContentLoaded', () => {
    $('admin-logout')?.addEventListener('click', event => busy(event.currentTarget, logout));
    $('admin-refresh')?.addEventListener('click', render);
    $('admin-menu').addEventListener('click', () => {
      const open = $('admin-sidebar').classList.toggle('open');
      $('admin-menu').setAttribute('aria-expanded', String(open));
    });
    $('admin-dialog').addEventListener('cancel', event => {
      if ($('admin-dialog').dataset.busy === 'true') event.preventDefault();
    });
    window.addEventListener('hashchange', render);
    const account = AccessService.getCurrentUser();
    if (account) openWorkspace(account);
    else reset();
  });

  function jumpTo(screen, opts = {}) {
    if (!screen) return;
    if (opts.searchKey && opts.searchQuery && ['stuBody', 'parentsTableBody'].includes(opts.searchKey)) {
      window.StaffUI?.setSearch?.(opts.searchKey, opts.searchQuery);
    } else if ((opts.searchKey && opts.searchQuery) || opts.scrollTo || opts.tab) {
      pendingJump = { screen, searchKey: opts.searchKey || null, searchQuery: opts.searchQuery || '', scrollTo: opts.scrollTo || null, tab: opts.tab || null };
    }
    window.showS(screen);
  }

  return { $, esc, money, date, query, api, isAbortError, heading, table, tag, button, kpi, emptyRow, actions, options, pager, bindPager, busy,
    notify, dialog, formDialog, confirmDialog, mountPeriodPicker, jumpTo, logout, render, currentScreen, view:name => window.AdminViews[name],
    get period() { return period; }, set period(value) { period = value; },
    register:(name, handler) => { screens[name] = handler; }, get user() { return user; } };
})();

window.showS = id => {
  if (Admin.currentScreen() === id) Admin.render();
  else location.hash = `/${document.body.dataset.portal === 'admissions' ? 'staff' : 'admin'}/${id}`;
};
window.toast = (text, type) => Admin.notify(text, type === 'err');
window.showPublicLanding = () => { location.href = '/'; };
window.setPortal = (role, focus, screen) => {
  if (role === 'admin' && Admin.user?.role === 'ADMIN' && document.body.dataset.portal !== 'admissions') showS(screen || 'admin-dash');
  else if (role === 'staff' && Admin.user?.role === 'ADMIN') showS('staff-intake');
  else if (role === 'admin' && Admin.user?.role === 'ADMIN') location.href = `/admin#/admin/${screen || 'admin-dash'}`;
  else toast('Vui lòng đăng nhập bằng tài khoản đúng vai trò.', 'info');
};
window.toggleUserDropdown = () => {
  const open = document.getElementById('userDropdown').classList.toggle('show');
  document.getElementById('admin-avatar').setAttribute('aria-expanded', String(open));
  if (open) document.getElementById('notifPanel')?.classList.remove('open');
};
window.openAccountManagement = () => showS('accounts');
window.handleLogout = async () => Admin.logout();
window.openChangePwdModal = () => AccountUI.password();
const readNotifIds = new Set();
window.syncNotifBadge = () => {
  const unread = document.querySelectorAll('#notifPanel .np-item.unread').length;
  const badge = Admin.$('nCount');
  if (!badge) return;
  badge.textContent = String(unread);
  badge.style.display = unread > 0 ? 'grid' : 'none';
};
window.markNotifItemRead = el => {
  if (el) {
    el.classList.remove('unread');
    if (el.dataset.notifId) readNotifIds.add(el.dataset.notifId);
  }
  window.syncNotifBadge();
};
window.markAllNotifsRead = () => {
  document.querySelectorAll('#notifPanel .np-item').forEach(el => {
    el.classList.remove('unread');
    if (el.dataset.notifId) readNotifIds.add(el.dataset.notifId);
  });
  window.syncNotifBadge();
  toast('Đã đánh dấu đọc tất cả thông báo.', 'ok');
};
window.loadNotifications = async () => {
  if (document.body.dataset.portal === 'admissions') return window.loadStaffNotifications();
  const listEl = Admin.$('notifList');
  if (!listEl) return;
  try {
    const data = await Admin.api('/api/communication/notifications/admin-summary');
    const items = (data?.items || []).map(item => ({
      id: item.id,
      title: item.title,
      desc: item.desc,
      timestamp: item.timestamp,
      unread: !readNotifIds.has(item.id),
      attrs: `data-notif-id="${Admin.esc(item.id)}" data-act="open-notif" data-screen="${Admin.esc(item.screen)}"`,
    }));
    listEl.innerHTML = window.ECNotif.renderGroupedHtml(items);
    window.syncNotifBadge();
  } catch {
    window.syncNotifBadge();
  }
};
window.toggleNotif = async ev => {
  if (ev) ev.stopPropagation();
  const panel = Admin.$('notifPanel');
  if (!panel) return;
  const willOpen = !panel.classList.contains('open');
  panel.classList.toggle('open', willOpen);
  if (willOpen) await window.loadNotifications();
};

Admin.actions({
  'public-landing': () => window.showPublicLanding(),
  'toggle-notif': (_el, ev) => window.toggleNotif(ev),
  'mark-all-notifs': () => window.markAllNotifsRead(),
  'open-notif': el => {
    window.markNotifItemRead(el);
    if (el.dataset.screen) window.showS(el.dataset.screen);
    Admin.$('notifPanel')?.classList.remove('open');
  },
  'toggle-user-dropdown': () => window.toggleUserDropdown(),
  'open-account-mgmt': () => {
    window.openAccountManagement();
    Admin.$('userDropdown')?.classList.remove('show');
    Admin.$('admin-avatar')?.setAttribute('aria-expanded', 'false');
  },
  'logout': () => {
    window.handleLogout();
    Admin.$('userDropdown')?.classList.remove('show');
  },
  'print-window': () => window.print(),
  'set-portal': el => window.setPortal(el.dataset.portal, true, el.dataset.screen),
  'change-payroll-month': el => window.changePayrollMonth?.(el.value),
  'show-toast': el => window.toast(el.dataset.msg || '', el.dataset.tone || 'info'),
  'open-email-queue': () => Admin.jumpTo('admin-catalog', { tab: 'email' }),
  'open-cmdk': () => window.ECCmdK?.open(),
});

// ── Global Command Palette (Ctrl + K) for Admin & Giáo vụ ──
window.ECCmdK = (() => {
  const norm = v => String(v || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
  let items = [];
  let activeIdx = 0;
  let debounceTimer = null;
  let searchCtrl = null;
  let wired = false;

  function navScreens() {
    const list = [];
    document.querySelectorAll('#admin-nav button[data-screen]').forEach(btn => {
      if (btn.style.display === 'none' || btn.hidden) return;
      const screen = btn.dataset.screen;
      const title = btn.textContent.trim();
      list.push({ group: 'Màn hình chức năng', typeLabel: 'Màn hình', title, subtitle: `Chuyển tới ${title}`, screen, searchKey: null, searchQuery: null, scrollTo: null });
    });
    if (Admin.user?.role === 'ADMIN' && document.body.dataset.portal !== 'admissions') {
      list.push({ group: 'Màn hình chức năng', typeLabel: 'Email', title: 'Hàng đợi Email & Nhắc lịch', subtitle: 'Theo dõi trạng thái và gửi email thông báo', screen: 'admin-catalog', searchKey: null, searchQuery: null, scrollTo: null, tab: 'email' });
    }
    return list;
  }

  function renderList(dataItems, loading, queryText) {
    const box = Admin.$('cmdk-results');
    if (!box) return;
    const q = norm(queryText);
    const matchedScreens = navScreens().filter(s => !q || norm(`${s.title} ${s.subtitle} ${s.screen}`).includes(q)).slice(0, q ? 5 : 8);
    const remoteItems = (dataItems || []).map(r => ({ ...r, group: 'Dữ liệu hệ thống' }));
    items = [...remoteItems, ...matchedScreens];
    if (activeIdx >= items.length) activeIdx = 0;

    if (!items.length && !loading) {
      box.innerHTML = `<div class="cmdk-empty">Không tìm thấy kết quả khớp với "<b>${Admin.esc(queryText)}</b>".</div>`;
      return;
    }

    let html = '';
    if (loading) {
      html += `<div class="cmdk-status" role="status">Đang tìm kiếm dữ liệu hệ thống…</div>`;
    }
    let lastGroup = '';
    items.forEach((it, idx) => {
      if (it.group !== lastGroup) {
        lastGroup = it.group;
        html += `<div class="cmdk-group">${Admin.esc(lastGroup)}</div>`;
      }
      html += `<button type="button" class="cmdk-item ${idx === activeIdx ? 'active' : ''}" role="option" aria-selected="${idx === activeIdx}" data-cmdk-idx="${idx}">
        <div class="cmdk-item-main">
          <strong>${Admin.esc(it.title)}</strong>
          <span>${Admin.esc(it.subtitle || '')}</span>
        </div>
        <span class="cmdk-item-tag">${Admin.esc(it.typeLabel || 'Mở')}</span>
      </button>`;
    });
    box.innerHTML = html;
  }

  function updateActive(nextIdx) {
    if (!items.length) return;
    activeIdx = (nextIdx + items.length) % items.length;
    const box = Admin.$('cmdk-results');
    if (!box) return;
    box.querySelectorAll('[data-cmdk-idx]').forEach(el => {
      const on = Number(el.dataset.cmdkIdx) === activeIdx;
      el.classList.toggle('active', on);
      el.setAttribute('aria-selected', String(on));
      if (on) el.scrollIntoView({ block: 'nearest' });
    });
  }

  function execute(idx) {
    const item = items[idx];
    if (!item?.screen) return;
    close();
    Admin.jumpTo(item.screen, { searchKey: item.searchKey, searchQuery: item.searchQuery, scrollTo: item.scrollTo, tab: item.tab });
  }

  function triggerSearch(raw) {
    clearTimeout(debounceTimer);
    searchCtrl?.abort();
    const q = String(raw || '').trim();
    activeIdx = 0;
    if (!q) {
      renderList([], false, '');
      return;
    }
    renderList([], true, q);
    debounceTimer = setTimeout(async () => {
      searchCtrl = new AbortController();
      try {
        const res = await Admin.api(`/api/reporting/dashboard/quick-search?${Admin.query({ q })}`, 'GET', undefined, { signal: searchCtrl.signal });
        if (Admin.$('cmdk-dialog')?.open && Admin.$('cmdk-input')?.value.trim() === q) {
          renderList(res?.items || [], false, q);
        }
      } catch (err) {
        if (!Admin.isAbortError(err) && Admin.$('cmdk-dialog')?.open) {
          renderList([], false, q);
        }
      }
    }, 200);
  }

  function wire() {
    if (wired) return;
    const dlg = Admin.$('cmdk-dialog');
    const inp = Admin.$('cmdk-input');
    const box = Admin.$('cmdk-results');
    if (!dlg || !inp || !box) return;
    wired = true;

    dlg.addEventListener('click', ev => { if (ev.target === dlg) close(); });
    inp.addEventListener('input', () => triggerSearch(inp.value));
    inp.addEventListener('keydown', ev => {
      if (ev.key === 'ArrowDown') { ev.preventDefault(); updateActive(activeIdx + 1); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); updateActive(activeIdx - 1); }
      else if (ev.key === 'Enter') { ev.preventDefault(); execute(activeIdx); }
    });
    box.addEventListener('click', ev => {
      const btn = ev.target.closest('[data-cmdk-idx]');
      if (btn) execute(Number(btn.dataset.cmdkIdx));
    });
    box.addEventListener('mousemove', ev => {
      const btn = ev.target.closest('[data-cmdk-idx]');
      if (btn && Number(btn.dataset.cmdkIdx) !== activeIdx) updateActive(Number(btn.dataset.cmdkIdx));
    });
  }

  function open() {
    if (!Admin.user) return;
    wire();
    const dlg = Admin.$('cmdk-dialog');
    const inp = Admin.$('cmdk-input');
    if (!dlg || !inp) return;
    Admin.$('notifPanel')?.classList.remove('open');
    Admin.$('userDropdown')?.classList.remove('show');
    inp.value = '';
    activeIdx = 0;
    renderList([], false, '');
    if (!dlg.open) dlg.showModal();
    requestAnimationFrame(() => inp.focus());
  }

  function close() {
    clearTimeout(debounceTimer);
    searchCtrl?.abort();
    const dlg = Admin.$('cmdk-dialog');
    if (dlg?.open) dlg.close();
  }

  document.addEventListener('keydown', ev => {
    if ((ev.ctrlKey || ev.metaKey) && !ev.altKey && ev.key.toLowerCase() === 'k') {
      ev.preventDefault();
      const dlg = Admin.$('cmdk-dialog');
      if (dlg?.open) close();
      else open();
    }
  });

  return { open, close };
})();
