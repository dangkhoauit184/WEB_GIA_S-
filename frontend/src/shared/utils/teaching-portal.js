/* Shared Teaching Portal engine for Teacher, Tutor, and Teaching Assistant roles. */
window.TeachingPortal = (() => {
  "use strict";

  const ICONS = [
    '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
    '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4m8-4v4M3 10h18"/>',
    '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    '<path d="M4 3h16v18H4zM8 7h8M8 11h8M8 15h5"/>',
    '<path d="m3 10 9-7 9 7v11H3zM9 21v-8h6v8"/>',
    '<path d="m12 3 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z"/>',
    '<path d="M14 3H4v18h16V9M14 3v6h6M8 13h8M8 17h5"/>',
    '<path d="M4 3h16v18H4zM8 7h8M8 11h8M8 15h8M8 18h4"/>',
  ];

  const CLASS_TYPE_LABELS = {
    kem_1_1: "Kèm 1:1",
    kem_1_2: "Kèm 1:2",
    nhom: "Lớp nhóm",
  };

  const BASE_LABELS = {
    du_kien: "Sắp diễn ra",
    dang_day: "Đang dạy",
    da_day: "Đã dạy",
    huy: "Đã hủy",
    doi: "Đã đổi lịch",
    cho_duyet: "Chờ xử lý",
    da_duyet: "Đã duyệt",
    tu_choi: "Từ chối",
    da_huy: "Đã hủy",
    cho: "Chờ phản hồi",
    dong_y: "Đồng ý",
    dang_hoc: "Đang học",
    sap_bat_dau: "Sắp bắt đầu",
    hoan_thanh: "Hoàn thành",
    tam_dung: "Tạm dừng",
    nghi_day: "Nghỉ cả lớp",
    doi_lich: "Đổi lịch",
    bao_ban: "Xin nghỉ cá nhân",
    doi_gio: "Đổi giờ hỗ trợ",
    dieu_chinh_cong: "Điều chỉnh công",
    xin_lop: "Xin nhận lớp",
    mo: "Đang mở",
    da_chot: "Đã chốt",
    da_tra: "Đã trả",
    hop_le: "Hợp lệ",
    chua_check: "Chưa check-in",
    hoc_thu: "Học thử",
    da_roi: "Đã rời lớp",
    tam_nghi: "Tạm nghỉ",
    cho_xep_lop: "Chờ xếp lớp",
    dang_mo: "Đang mở tuyển",
    da_du_nguoi: "Đã đủ người",
    da_dong: "Đã đóng",
  };

  function mount(cfg) {
    if (!AccessService.requireAuth([cfg.role])) return;

    const p = cfg.prefix;
    const screens = cfg.screens;
    const labels = { ...BASE_LABELS, ...(cfg.statusLabels || {}) };
    const text = cfg.text;
    const ep = cfg.endpoints;

    const state = {
      workspace: null,
      proposals: [],
      opportunities: [],
      shiftOpenings: [],
      notifications: [],
      tab: "dash",
      sessionId: null,
      detail: null,
      dirty: false,
      materialDirty: false,
      calendarMode: "week",
      calendarDate: "",
      availabilityMode: "week",
      availabilityDate: "",
      requestFilter: "",
      recruitTab: "openings",
      month: "",
      classFilter: "",
    };

    const content = document.getElementById(`${p}-content`);
    const dialog = document.getElementById(`${p}-dialog`);
    const dialogContent = document.getElementById(`${p}-dialog-content`);
    let toastTimer;
    let renderVersion = 0;
    let availabilityInProfile = false;
    const requestDrafts = { byKey: {}, lastReason: "" };
    let profileUpdate = Promise.resolve();
    let pendingGuardStay = null;
    let pendingGuardProceed = null;

    const escape = (value) =>
      String(value ?? "").replace(
        /[&<>"']/g,
        (ch) =>
          ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;",
          })[ch],
      );
    const api = async (path, method = "get", body) =>
      (await HttpService[method](path, body)).data;
    const empty = (msg) => `<div class="tp-empty">${escape(msg)}</div>`;
    const button = (label, action, id = "", style = "", disabled = false) =>
      `<button type="button" class="btn sm ${style}" data-action="${action}" data-id="${escape(id)}" ${disabled ? "disabled" : ""}>${label}</button>`;
    const head = (title, subtitle = "", actions = "") =>
      `<div class="pg-head"><div><h1>${escape(title)}</h1>${subtitle ? `<p class="sub">${escape(subtitle)}</p>` : ""}</div><div class="tp-actions">${actions}</div></div>`;
    const date = (value) =>
      value
        ? new Intl.DateTimeFormat("vi-VN", { timeZone: "UTC" }).format(
            new Date(value.slice(0, 10) + "T12:00:00Z"),
          )
        : "—";
    const datetime = (value) =>
      value ? `${value.slice(11, 16)} · ${date(value)}` : "—";
    const time = (value) => value?.slice(0, 5) || "—";
    const formatHours = (mins) => Number((Number(mins || 0) / 60).toFixed(2));
    const today = () => state.workspace.serverNow.slice(0, 10);
    const addDays = (value, count) =>
      new Date(Date.parse(value + "T12:00:00Z") + count * 86400000)
        .toISOString()
        .slice(0, 10);
    const monday = (value) =>
      addDays(value, -((new Date(value + "T12:00:00Z").getUTCDay() + 6) % 7));
    const sessionTitle = (session) =>
      `${session.maLop} · ${date(session.ngay)} · ${time(session.gioBatDau)}–${time(session.gioKetThuc)}`;
    const disabledSession = (session) =>
      ["huy", "doi"].includes(session.trangThai) ||
      session.kyCong !== "mo" ||
      session.vaiTro !== cfg.vaiTro;
    const isSessionDone = (session) =>
      cfg.useAssignmentDoneStatus
        ? session.phanCongTrangThai === "da_day"
        : session.trangThai === "da_day";
    const classTypeTag = (value) =>
      cfg.showClassType && value
        ? `<span class="tag ${value === "nhom" ? "w" : "i"}">${escape(CLASS_TYPE_LABELS[value] || value)}</span>`
        : "";
    const isHomeMarker = (room) =>
      /^tại\s*nhà\s*học\s*viên$/i.test(String(room || "").trim());
    const isVirtualRoom = (room) =>
      /^(online|google\s*meet)$/i.test(String(room || "").trim());
    const isOnlineSession = (session) => {
      if (isVirtualRoom(session.phongHoc)) return true;
      if (
        session.tenCoSo ||
        session.coSoId ||
        isHomeMarker(session.phongHoc) ||
        String(session.phongHoc || "").trim() !== ""
      ) {
        return false;
      }
      return session.hinhThuc === "online";
    };
    const sessionRoomLabel = (session) => {
      const r = String(session.phongHoc || "").trim();
      return !r || isVirtualRoom(r) || isHomeMarker(r) ? "" : r;
    };
    const formatPlace = (session, missingText = "Trực tuyến") =>
      isOnlineSession(session)
        ? "Trực tuyến"
        : isHomeMarker(session.phongHoc)
          ? "Tại nhà học viên"
          : session.tenCoSo || session.diaDiem || missingText;
    const formatPlaceWithRoom = (session, missingText = "Trực tuyến") => {
      const place = formatPlace(session, missingText);
      const room = sessionRoomLabel(session);
      return room ? `${place} · ${room}` : place;
    };

    function tag(value, fallback) {
      const style = [
        "da_day",
        "da_duyet",
        "dong_y",
        "hop_le",
        "dang_hoc",
        "da_du_nguoi",
      ].includes(value)
        ? "ok"
        : ["huy", "tu_choi", "da_huy", "da_dong"].includes(value)
          ? "r"
          : ["cho", "cho_duyet", "du_kien", "dang_mo"].includes(value)
            ? "w"
            : "i";
      return `<span class="tag ${style}">${escape(labels[value] || fallback || value)}</span>`;
    }

    function link(value, label) {
      try {
        if (!value) return "";
        const isLocalPath =
          value.startsWith("/") &&
          !value.startsWith("//") &&
          !value.includes("\\");
        const url = new URL(value, isLocalPath ? location.origin : undefined);
        if (!["http:", "https:"].includes(url.protocol)) return "";
        return `<a class="btn sm" href="${escape(url.href)}" target="_blank" rel="noopener noreferrer">${escape(label)}</a>`;
      } catch {
        return "";
      }
    }

    function table(headers, rows, emptyMessage = "Chưa có dữ liệu.") {
      return `<div class="tw"><table><thead><tr>${headers.map((label) => `<th>${label}</th>`).join("")}</tr></thead><tbody>${rows.length ? rows.join("") : `<tr><td colspan="${headers.length}">${empty(emptyMessage)}</td></tr>`}</tbody></table></div>`;
    }

    function toast(message) {
      const element = document.getElementById(`${p}-toast`);
      element.textContent = message;
      element.hidden = false;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => {
        element.hidden = true;
      }, 5000);
    }

    function menu(open) {
      document.body.classList.toggle("menu-open", open);
      document.getElementById(`${p}-backdrop`).hidden = !open;
      document
        .getElementById(`${p}-menu`)
        .setAttribute("aria-expanded", String(open));
    }

    function modal(title, body) {
      dialogContent.innerHTML = `<div class="tp-dialog-head"><h2 id="${p}-dialog-title">${escape(title)}</h2>${button("✕", "close", "", "", false)}</div><div class="tp-dialog-body">${body}</div>`;
      if (!dialog.open) dialog.showModal();
    }

    function formFoot(label = "Gửi yêu cầu") {
      return `<p class="tp-error" data-form-error role="alert" hidden></p><div class="tp-dialog-foot">${button("Hủy", "close")}<button class="btn p" type="submit">${label}</button></div>`;
    }

    function field(label, name, value = "", type = "text", extra = "") {
      if (type === "datetime-local") {
        const parts = value.replace(" ", "T").split("T");
        return `<fieldset class="tp-date-time" data-date-time="${name}"><legend>${escape(label)}</legend><div class="tp-form-grid">
          ${field("Ngày", name + "Date", parts[0] || "", "date", extra)}
          ${field("Giờ", name + "Time", parts[1]?.slice(0, 5) || "", "time", extra)}</div></fieldset>`;
      }
      if (type === "time") {
        return `<div class="tp-field"><label for="${p}-input-${name}">${escape(label)}</label><input id="${p}-input-${name}" name="${name}" type="text" data-time24 value="${escape(value)}" placeholder="HH:mm" maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" aria-describedby="${p}-error-${name}" ${extra}><small id="${p}-error-${name}" class="tp-field-error" data-field-error aria-live="polite" hidden></small></div>`;
      }
      if (type === "date") {
        return `<div class="tp-field"><label for="${p}-input-${name}">${escape(label)}</label><input id="${p}-input-${name}" name="${name}" type="date" value="${escape(value)}" aria-describedby="${p}-error-${name}" ${extra}><small id="${p}-error-${name}" class="tp-field-error" data-field-error aria-live="polite" hidden></small></div>`;
      }
      return `<label>${escape(label)}<input name="${name}" type="${type}" value="${escape(value)}" ${extra}></label>`;
    }

    const validTime = (value) => /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(value);
    function dateTimeValue(values, name) {
      const day = values.get(name + "Date");
      const hour = values.get(name + "Time");
      return day && hour ? day + "T" + hour : null;
    }

    function fieldError(control, message = "") {
      control.setCustomValidity(message);
      if (message) control.setAttribute("aria-invalid", "true");
      else control.removeAttribute("aria-invalid");
      const feedback = control
        .closest(".tp-field")
        ?.querySelector("[data-field-error]");
      if (feedback) {
        feedback.textContent = message;
        feedback.hidden = !message;
      }
    }

    function validateTimeFields(form) {
      let valid = true;
      form
        .querySelectorAll("[data-time24],input[type=date]")
        .forEach((control) => {
          let message = "";
          if (!control.value && (control.required || control.validity.badInput))
            message = control.hasAttribute("data-time24")
              ? "Vui lòng nhập giờ theo dạng HH:mm, từ 00:00 đến 23:59."
              : "Vui lòng chọn ngày hợp lệ.";
          else if (
            control.value &&
            control.hasAttribute("data-time24") &&
            !validTime(control.value)
          )
            message =
              "Giờ cần có dạng HH:mm, từ 00:00 đến 23:59. Ví dụ 12:00 là buổi trưa, 18:00 là buổi tối.";
          fieldError(control, message);
          if (message) valid = false;
        });
      form.querySelectorAll("[data-date-time]").forEach((group) => {
        const day = group.querySelector("input[type=date]");
        const hour = group.querySelector("[data-time24]");
        if (Boolean(day.value) !== Boolean(hour.value)) {
          fieldError(
            day.value ? hour : day,
            day.value ? "Vui lòng nhập giờ." : "Vui lòng chọn ngày.",
          );
          valid = false;
        }
      });
      return valid;
    }

    function validateRequest() {
      const form = document.getElementById(`${p}-request-form`);
      if (!form) return true;
      let valid = validateTimeFields(form);
      if (valid && form.elements.loai.value === cfg.rescheduleType) {
        const origin = state.workspace.sessions.find(
          (s) => String(s.id) === String(form.elements.buoiHocId?.value || ""),
        );
        if (form.elements.gioKetThuc.value <= form.elements.gioBatDau.value) {
          fieldError(
            form.elements.gioKetThuc,
            "Giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.",
          );
          valid = false;
        } else if (
          origin &&
          form.elements.ngayMoi.value === origin.ngay &&
          form.elements.gioBatDau.value === time(origin.gioBatDau) &&
          form.elements.gioKetThuc.value === time(origin.gioKetThuc)
        ) {
          fieldError(
            form.elements.gioBatDau,
            "Ngày hoặc giờ đề xuất phải khác lịch hiện tại của ca học.",
          );
          valid = false;
        }
        if (
          valid &&
          form.elements.ngayMoi.value +
            " " +
            form.elements.gioBatDau.value +
            ":00" <=
            state.workspace.serverNow
        ) {
          fieldError(
            form.elements.ngayMoi,
            "Ngày và giờ đề xuất phải sau thời điểm hiện tại.",
          );
          valid = false;
        }
      }
      if (valid && form.elements.loai.value === "dieu_chinh_cong") {
        const values = new FormData(form);
        if (
          dateTimeValue(values, "checkoutMoi") <=
          dateTimeValue(values, "checkinMoi")
        ) {
          fieldError(
            form.elements.checkoutMoiTime,
            "Check-out đề nghị phải sau Check-in đề nghị. Kiểm tra cả ngày và giờ.",
          );
          valid = false;
        }
      }
      form.querySelector("[type=submit]").disabled =
        !valid ||
        !form.elements.buoiHocId.value ||
        form.hasAttribute("aria-busy");
      return valid;
    }

    const options = (values, selected) =>
      Object.entries(values)
        .map(
          ([value, label]) =>
            `<option value="${escape(value)}" ${String(selected ?? "") === value ? "selected" : ""}>${escape(label)}</option>`,
        )
        .join("");
    const select = (label, name, values, selected, extra = "") =>
      `<label>${label}<select aria-label="${escape(label)}" name="${name}" ${extra}>${options(values, selected)}</select></label>`;
    const textarea = (label, name, value = "", maxlength = 10000, rows = 2) =>
      `<label>${label}<textarea name="${name}" maxlength="${maxlength}" rows="${rows}">${escape(value)}</textarea></label>`;

    function periodStatus(ym) {
      const [y, m] = String(ym || "").split("-").map(Number);
      const hit = (state.workspace?.periods || []).find(
        (item) => Number(item.nam) === y && Number(item.thang) === m,
      );
      return hit ? hit.trangThai : "mo";
    }

    async function allProposals() {
      const items = [];
      let page = 1;
      let total;
      do {
        const response = await api(
          `/academic/admissions/proposals?perPage=100&page=${page++}`,
        );
        items.push(...response.items);
        total = response.total;
      } while (items.length < total);
      return items;
    }

    async function load() {
      if (cfg.hasProposals) {
        const [workspace, proposals, opportunities, shiftOpenings, notifications] =
          await Promise.all([
            api(ep.workspace),
            allProposals(),
            api(ep.opportunities),
            api("/academic/scheduling/openings"),
            api("/communication/notifications"),
          ]);
        state.workspace = workspace;
        state.proposals = Array.isArray(proposals) ? proposals : [];
        state.opportunities = Array.isArray(opportunities) ? opportunities : [];
        state.shiftOpenings = Array.isArray(shiftOpenings) ? shiftOpenings : [];
        state.notifications = Array.isArray(notifications) ? notifications : [];
      } else {
        const [workspace, shiftOpenings, notifications] = await Promise.all([
          api(ep.workspace),
          api("/academic/scheduling/openings"),
          api("/communication/notifications"),
        ]);
        state.workspace = workspace;
        state.shiftOpenings = Array.isArray(shiftOpenings) ? shiftOpenings : [];
        state.notifications = Array.isArray(notifications) ? notifications : [];
      }

      state.calendarDate ||= today();
      state.availabilityDate ||= today();
      state.month ||= today().slice(0, 7);
      if (
        state.sessionId &&
        !state.workspace.sessions.some(
          (session) => String(session.id) === String(state.sessionId),
        )
      ) {
        state.sessionId = null;
      }
      const profile = state.workspace.profile;
      document.getElementById(`${p}-name`).textContent = profile.hoTen;
      const udName = document.getElementById(`${p}-ud-name`);
      if (udName) udName.textContent = profile.hoTen;
      document.getElementById(`${p}-avatar`).textContent = AccountUI.initial(
        profile.hoTen,
      );
      document.getElementById(`${p}-date`).textContent = window.ECNotif
        ? window.ECNotif.formatTopbarDate(today())
        : date(today());
      const unread = state.notifications.filter(
        (notification) => !Number(notification.daDoc),
      ).length;
      const badge = document.getElementById(`${p}-unread`);
      if (badge) {
        badge.textContent = String(unread > 99 ? "99+" : unread);
        badge.style.display = unread > 0 ? "grid" : "none";
      }
      renderNotificationsPanel();
    }

    const canOpenLog = (session) =>
      Boolean(session?.checkinLuc) || session?.trangThai === "da_day";

    function sessionRows(sessions) {
      return sessions.map((session) => {
        const room = sessionRoomLabel(session);
        return `<tr><td><b>${escape(session.maLop)}</b>${cfg.showClassType ? " " + classTypeTag(session.loaiLop) : ""}<br><small>${escape(session.tenLop)}</small></td><td><b>${date(session.ngay)}</b><br><small>${time(session.gioBatDau)}–${time(session.gioKetThuc)}${session.loai === "bu" ? " · Học bù" : ""}</small></td><td>${escape(formatPlace(session, cfg.placeFallback || "Trực tuyến"))}${room ? `<br><small>${escape(room)}</small>` : ""}</td><td>${tag(session.trangThai)}</td><td class="act-col"><div class="act-row">${button("Xem ca", "session", session.id)}${canOpenLog(session) ? button("Ghi sổ", "log", session.id) : ""}</div></td></tr>`;
      });
    }

    function dashboardStatus(session) {
      if (["huy", "doi"].includes(session.trangThai))
        return tag(session.trangThai);
      if (session.checkoutLuc) return '<span class="tag g">Đã Check-out</span>';
      if (session.checkinLuc) return '<span class="tag i">Đã Check-in</span>';
      if (session.ngay + " " + session.gioKetThuc <= state.workspace.serverNow)
        return '<span class="tag w">Chưa Check-in</span>';
      if (session.ngay + " " + session.gioBatDau <= state.workspace.serverNow)
        return `<span class="tag w">${escape(text.onTimeBadge)}</span>`;
      return session.loai === "bu"
        ? '<span class="tag purple">Học bù · Sắp tới</span>'
        : '<span class="tag i">Sắp diễn ra</span>';
    }

    function todayBanner(sessions) {
      const now = state.workspace.serverNow;
      const session =
        sessions.find((item) => item.checkinLuc && !item.checkoutLuc) ||
        sessions.find(
          (item) => !item.checkoutLuc && item.ngay + " " + item.gioKetThuc > now,
        );
      if (!session) {
        const message = !sessions.length
          ? text.noTodayShift
          : sessions.every((item) => item.checkoutLuc)
            ? text.allTodayDone
            : "Các ca hôm nay đã qua khung giờ dự kiến.";
        return `<section class="tp-session-banner tp-dashboard-banner"><div><span class="tag">${escape(text.todayTag)}</span><h2>${message}</h2></div>${button("Xem lịch tuần", "week-schedule", "", "p")}</section>`;
      }
      const classroom = state.workspace.classes.find(
        (item) => String(item.id) === String(session.lopId),
      );
      const toMinutes = (value) =>
        Number(value.slice(0, 2)) * 60 + Number(value.slice(3, 5));
      const duration = toMinutes(session.gioKetThuc) - toMinutes(session.gioBatDau);
      const heading = session.checkinLuc
        ? "Ca đã Check-in hôm nay"
        : session.ngay + " " + session.gioBatDau <= now
          ? text.todayInProgress
          : text.todayUpcoming;
      const placePrefix = cfg.showClassType
        ? `${escape(CLASS_TYPE_LABELS[session.loaiLop] || "Lớp kèm")} · `
        : "";
      return `<section class="tp-session-banner tp-dashboard-banner"><div><span class="tag">${heading}</span>
        <h2>${escape(session.maLop)} — ${escape(session.tenLop)}</h2>
        <p>${placePrefix}${escape(formatPlaceWithRoom(session, cfg.placeDetailFallback || "Trực tuyến"))}</p>
        <p><b>${time(session.gioBatDau)}–${time(session.gioKetThuc)}</b> (${formatHours(duration)} giờ)${classroom ? ` · ${classroom.siSo} học viên` : ""}</p></div>
        ${button("Xem chi tiết ca →", "session", session.id, "p")}</section>`;
    }

    function dashboard() {
      const workspace = state.workspace;
      const sessions = workspace.sessions.filter(
        (session) =>
          session.ngay === today() && !["huy", "doi"].includes(session.trangThai),
      );
      const weekStart = monday(today());
      const nextWeek = addDays(weekStart, 7);
      const weekSessions = workspace.sessions.filter(
        (session) => session.ngay >= weekStart && session.ngay < nextWeek,
      );
      const dayLabel = (day) =>
        (day === today()
          ? "Hôm nay"
          : new Intl.DateTimeFormat("vi-VN", {
              weekday: "long",
              timeZone: "UTC",
            }).format(new Date(day + "T12:00:00Z"))) +
        ", " +
        date(day);
      const pending = cfg.hasProposals
        ? state.proposals.filter(
            (proposal) =>
              proposal.ttNhanSu === "cho" &&
              !["da_chot", "huy"].includes(proposal.trangThaiYeuCau),
          )
        : [];
      const openShifts = state.shiftOpenings.filter(
        (item) => item.trangThai === "dang_mo" && !item.donCuaToi && item.duDieuKien,
      );
      const pendingRequests = workspace.requests.filter(
        (req) => req.trangThai === "cho_duyet",
      );
      const monthSessions = workspace.sessions.filter(
        (session) =>
          session.ngay.startsWith(today().slice(0, 7)) &&
          session.trangThaiCong !== "tu_choi",
      );
      const minutes = monthSessions.reduce(
        (sum, session) => sum + Number(session.soPhutTinhCong || 0),
        0,
      );
      const stats = [
        [sessions.length, text.statToday],
        [workspace.classes.length, text.statClasses],
        [pending.length + openShifts.length, text.statOpenings],
        [`${formatHours(minutes)} giờ`, "Giờ công tháng này"],
      ];

      const openingsHtml =
        openShifts.length || pending.length
          ? openShifts
              .slice(0, cfg.hasProposals ? 3 : 5)
              .map(
                (item) =>
                  `<div class="tp-row"><div><b>${escape(item.maLop)}</b> <small class="code-short">${escape(item.maDeXuat)}</small>${cfg.showClassType ? " " + classTypeTag(item.loaiLop) : ""}<small>${date(item.ngay)} · ${time(item.gioBatDau)}–${time(item.gioKetThuc)} · ${escape(item.tenMon)}</small></div>${button("Ứng tuyển", "tab", "recruit", "p")}</div>`,
              )
              .join("") +
            pending
              .slice(0, 3)
              .map(
                (proposal) =>
                  `<div class="tp-row"><div><b>${escape(proposal.maYc)}</b><small>${escape(proposal.tenHocVien || proposal.hoTenLienHe || text.newRequestFallback)}</small></div>${button("Xem", "tab", "recruit")}</div>`,
              )
              .join("")
          : empty(text.noOpenings);

      const reqBtnLabel =
        pendingRequests.length
          ? `+ Gửi đơn từ (${pendingRequests.length} chờ)`
          : "+ Gửi đơn từ";

      return (
        head(
          `Xin chào, ${workspace.profile.hoTen}`,
          `Tuần ${date(weekStart)} – ${date(addDays(weekStart, 6))}`,
          button(reqBtnLabel, "request", "", "p"),
        ) +
        `<div class="tp-stats">${stats.map(([value, label]) => `<div class="card tp-stat"><strong>${value}</strong><span>${label}</span></div>`).join("")}</div>` +
        `<div class="tp-grid"><div>${todayBanner(sessions)}<div class="card tp-week-assignments"><div class="row-b"><div><h2>Lịch phân công trong tuần</h2><p class="tp-muted">${date(weekStart)} – ${date(addDays(weekStart, 6))}</p></div>${button("Xem lịch", "week-schedule")}</div>${table(
          [
            "Ngày · Giờ",
            "Lớp · Địa điểm",
            "Trạng thái",
            "Thao tác",
          ],
          weekSessions.map(
            (session) => `<tr><td><b>${dayLabel(session.ngay)}</b><br><small>${time(session.gioBatDau)}–${time(session.gioKetThuc)}</small></td>
          <td><b>${escape(session.maLop)}</b> · ${escape(session.tenMon)}${cfg.showClassType ? " " + classTypeTag(session.loaiLop) : ""}${session.loai === "bu" ? ` <span class="tag purple">${escape(text.makeupShiftTag)}</span>` : ""}<br><small>${escape(formatPlaceWithRoom(session, cfg.placeFallback || "Trực tuyến"))}</small></td>
          <td>${dashboardStatus(session)}</td><td class="act-col"><div class="act-row">${button(session.checkinLuc ? "Xem ca" : "Chi tiết", "session", session.id, session.ngay === today() && !session.checkoutLuc ? "p" : "")}${session.checkinLuc ? button(text.logBtnLabel, "log", session.id) : ""}</div></td></tr>`,
          ),
        )}</div></div>
        <div><div class="card"><div class="row-b" style="margin-bottom:4px"><h2>${escape(text.dashOpeningsHeading)}</h2>${button("Xem tất cả", "tab", "recruit")}</div>${openingsHtml}</div>
        <div class="card"><div class="row-b" style="margin-bottom:4px"><h2>Thông báo gần đây</h2>${button("Tất cả", "notifications")}</div>${
          state.notifications
            .slice(0, 4)
            .map(
              (notification) =>
                `<div class="tp-row"><div><b>${escape(window.ECDate ? window.ECDate.replaceInlineDates(notification.tieuDe) : notification.tieuDe)}</b><small class="clamp-2">${escape(window.ECDate ? window.ECDate.replaceInlineDates(notification.noiDung) : notification.noiDung)}</small></div></div>`,
            )
            .join("") || empty("Chưa có thông báo.")
        }</div></div></div>`
      );
    }

    function calendarStatus(session) {
      if (["huy", "doi"].includes(session.trangThai)) return "cancelled";
      if (session.checkoutLuc || isSessionDone(session)) return "completed";
      if (session.checkinLuc) return "active";
      return session.loai === "bu" ? "makeup" : "upcoming";
    }

    function calendarCard(session, compact = false) {
      const status = calendarStatus(session);
      const statusLabel = {
        cancelled: "Đã hủy / Đổi lịch",
        completed: "Hoàn tất",
        active: "Đã Check-in",
        makeup: text.calendarMakeupLabel,
        upcoming: "",
      }[status];
      const title = escape(sessionTitle(session) + (statusLabel ? " · " + statusLabel : ""));
      if (compact)
        return `<button type="button" class="cal-m-chip ${status}" data-action="session" data-id="${session.id}" title="${title}"><span>${time(session.gioBatDau)}</span><b>${escape(session.maLop)}</b>${session.checkinLuc ? "<span>✓</span>" : ""}</button>`;
      const placeLine = formatPlaceWithRoom(session, cfg.placeFallback || "Trực tuyến");
      return `<button type="button" class="ses-card ${status}" data-action="session" data-id="${session.id}" title="${title}">
        ${statusLabel ? `<span class="tp-calendar-badge">${escape(statusLabel)}</span>` : ""}
        <span class="sc-time">${time(session.gioBatDau)} – ${time(session.gioKetThuc)}</span>
        <span class="sc-code">${escape(session.maLop)}</span>
        <span class="sc-subj clamp-2">${escape(session.tenMon)} · ${escape(session.tenLop)}</span>
        <span class="sc-loc clamp-1" title="${escape(placeLine)}">${escape(placeLine)}</span>
      </button>`;
    }

    function calendarPeriod(selected, view) {
      const first = selected.slice(0, 7) + "-01";
      const start = monday(view === "month" ? first : selected);
      const nextMonth = new Date(first + "T12:00:00Z");
      nextMonth.setUTCMonth(nextMonth.getUTCMonth() + 1);
      const monthEnd = addDays(nextMonth.toISOString().slice(0, 10), -1);
      const count = (Date.parse(monthEnd) - Date.parse(start)) / 86400000 + 1;
      const endWeek = addDays(start, 6);
      return {
        start,
        days: view === "month" ? Math.ceil(count / 7) * 7 : 7,
        range:
          view === "week"
            ? `Tuần: ${date(start).slice(0, 5)} – ${date(endWeek)}`
            : `Tháng ${selected.slice(5, 7)} / ${selected.slice(0, 4)}`,
        headings: ["THỨ 2", "THỨ 3", "THỨ 4", "THỨ 5", "THỨ 6", "THỨ 7", "CN"],
      };
    }

    const CAL_ICON_SVG = '<svg class="svg-ico" style="color:var(--pri)" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

    function schedule() {
      const view = state.calendarMode;
      const selected = state.calendarDate;
      const { start, days, range, headings } = calendarPeriod(selected, view);
      const sessions = state.workspace.sessions.filter(
        (session) =>
          !state.classFilter || String(session.lopId) === state.classFilter,
      );
      const cells = Array.from({ length: days }, (_, index) => {
        const day = addDays(start, index);
        const isToday = day === today();
        const rows = sessions.filter((session) => session.ngay === day);
        if (view === "month")
          return `<div class="cal-month-cell ${isToday ? "is-today" : ""} ${day.slice(0, 7) !== selected.slice(0, 7) ? "other-month" : ""}"><div class="row-b"><b>${Number(day.slice(8))}</b>${isToday ? '<span class="d-today-badge">Hôm nay</span>' : ""}</div>${rows.map((session) => calendarCard(session, true)).join("")}</div>`;
        return `<div class="cal-day-col ${isToday ? "is-today" : ""}"><div class="cal-col-head ${isToday ? "is-today" : ""}"><div class="d-name">${headings[index]}${isToday ? '<span class="d-today-badge">Hôm nay</span>' : ""}</div><div class="d-num">${day.slice(8)}/${day.slice(5, 7)}</div></div><div class="cal-col-body">${rows.map((session) => calendarCard(session)).join("") || '<div class="cal-col-empty">—</div>'}</div></div>`;
      }).join("");
      return (
        head(
          screens.schedule,
          "",
          button("Xuất lịch (.ics)", "export-ics") + button("Tải lại", "reload"),
        ) +
        `<div class="cal-box">
        <div class="cal-bar"><div class="row" style="gap:6px"><button type="button" class="cal-nav-btn" data-action="calendar-prev">‹ Trước</button>${button("Hôm nay", "calendar-today")}<button type="button" class="cal-nav-btn" data-action="calendar-next">Sau ›</button></div>
          <div><button type="button" class="cal-range-btn" data-action="calendar-pick-month" title="Chọn nhanh tháng / năm">${CAL_ICON_SVG}<span>${escape(range)}</span><span style="font-size:10px;color:var(--g400)">▾</span></button></div>
          <div class="seg"><button type="button" class="${view === "week" ? "on" : ""}" data-action="calendar-mode" data-id="week">Tuần</button><button type="button" class="${view === "month" ? "on" : ""}" data-action="calendar-mode" data-id="month">Tháng</button><button type="button" class="${view === "list" ? "on" : ""}" data-action="calendar-mode" data-id="list">Danh sách</button></div>
        </div>
        <div class="cal-filter-bar">${select("Lớp học", "class-filter", { "": "Tất cả lớp", ...Object.fromEntries(state.workspace.classes.map((item) => [item.id, item.maLop])) }, state.classFilter)}${state.classFilter ? button("Đặt lại lọc", "calendar-reset") : ""}</div>
        <div class="tp-calendar-scroll">${view === "list" ? table(["Lớp", "Ngày · Giờ", "Địa điểm", "Trạng thái", "Thao tác"], sessionRows(sessions.filter((session) => session.ngay.startsWith(selected.slice(0, 7))))) : view === "month" ? `<div class="tp-month-view"><div class="cal-month-head">${headings.map((label) => `<div class="cal-month-head-cell">${label}</div>`).join("")}</div><div class="cal-month-grid">${cells}</div></div>` : `<div class="cal-week-grid">${cells}</div>`}</div>
      </div>`
      );
    }

    function workMinutes(session) {
      if (session.soPhutTinhCong === null || session.soPhutTinhCong === undefined)
        return "—";
      let reason = "";
      if (
        Number(session.soPhutTinhCong) === 0 &&
        session.checkinLuc &&
        session.checkoutLuc
      ) {
        const start =
          session.gioLichBatDau || `${session.ngay} ${session.gioBatDau}`;
        const end =
          session.gioLichKetThuc || `${session.ngay} ${session.gioKetThuc}`;
        if (session.checkinLuc >= end)
          reason = `Check-in sau khi ca học đã kết thúc (${datetime(end)}).`;
        else if (session.checkoutLuc <= start)
          reason = `Check-out trước giờ bắt đầu ca (${datetime(start)}).`;
        else reason = "Thời gian trong khung lịch chưa đủ 1 phút.";
      }
      return `<span class="tp-work-minutes">${escape(formatHours(session.soPhutTinhCong))} giờ${reason ? `<small>${escape(reason)}</small>` : ""}</span>`;
    }

    function formatBytes(bytes) {
      const size = Number(bytes || 0);
      if (!size) return "";
      if (size < 1024) return `${size} B`;
      if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
      return `${(size / (1024 * 1024)).toFixed(2)} MB`;
    }

    function materialSummary(session) {
      const mat = session.taiLieu || {};
      if (!mat.coTaiLieu) {
        return `<p class="tp-muted">${escape(text.emptyMaterial)}</p>`;
      }
      const metaParts = [];
      if (mat.laTepTaiLen && mat.tenTep) {
        metaParts.push(
          `${mat.tenTep}${mat.kichThuoc ? " · " + formatBytes(mat.kichThuoc) : ""}`,
        );
      }
      const isLocalFile =
        mat.laTepTaiLen || (typeof mat.url === "string" && mat.url.startsWith("/"));
      return `<div class="tp-material-current">
        <div><b>${escape(mat.tieuDe || mat.tenTep || "Tài liệu chuẩn bị buổi học")}</b>
        ${metaParts.length ? `<small class="tp-muted" style="display:block">${escape(metaParts.join(" · "))}</small>` : ""}
        ${mat.ghiChu ? `<p class="tp-muted" style="margin:4px 0 0">${escape(mat.ghiChu)}</p>` : ""}</div>
        <div class="tp-actions">${link(mat.url, isLocalFile ? "Xem / Tải tệp" : "Mở liên kết tài liệu")}</div>
      </div>`;
    }

    function materialCard(session) {
      if (!cfg.canEditMaterial) {
        return `<div class="card"><div class="row-b" style="margin-bottom:8px"><h2>Tài liệu buổi học</h2><span class="tag">Chỉ xem</span></div>
          ${materialSummary(session)}
        </div>`;
      }
      const mat = session.taiLieu || {};
      const editable =
        !["huy", "doi"].includes(session.trangThai) &&
        session.vaiTro === "day_chinh";
      const formHtml = editable
        ? `<form id="${p}-material-form" data-session-id="${session.id}" style="margin-top:12px">
          <div class="tp-form-grid">
            <div class="full">
              <span class="tp-upload-caption">Tải tệp tài liệu chuẩn bị buổi học</span>
              <label class="tp-upload-drop" data-upload-drop>
                <input name="file" type="file" class="tp-upload-input" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.png,.jpg,.jpeg">
                <span class="tp-upload-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></span>
                <span class="tp-upload-text">
                  <b data-upload-title>Chọn tệp từ máy hoặc kéo thả vào đây</b>
                  <small>Hỗ trợ PDF, Word, PowerPoint, Excel, ảnh PNG/JPG · tối đa 10 MB</small>
                </span>
                <span class="tp-upload-cta">Chọn tệp</span>
              </label>
              <div class="tp-upload-picked" data-selected-file hidden></div>
            </div>
            ${field("Tiêu đề tài liệu", "tieuDe", mat.tieuDe || "", "text", 'maxlength="255" placeholder="VD: Bài giảng & BTVN tuần 4"')}
            ${field("Hoặc liên kết (URL)", "fileUrl", !mat.laTepTaiLen && /^https?:\/\//i.test(mat.url || "") ? mat.url : "", "url", 'maxlength="255" placeholder="https://..."')}
            <div class="full">${textarea("Hướng dẫn chuẩn bị (tùy chọn)", "ghiChu", mat.ghiChu || "", 15000)}</div>
          </div>
          <p class="tp-error" data-form-error role="alert" hidden></p>
          <div class="tp-actions" style="margin-top:10px">
            <button class="btn p sm" type="submit">Lưu tài liệu</button>
            ${mat.coTaiLieu ? button("Gỡ tài liệu", "remove-material", session.id, "danger") : ""}
          </div>
        </form>`
        : "";
      return `<div class="card"><h2>Tài liệu buổi học</h2>
        ${materialSummary(session)}
        ${formHtml ? (mat.coTaiLieu ? `<details style="margin-top:12px"><summary style="cursor:pointer;font-size:12.5px;font-weight:600;color:var(--pri-d)">Cập nhật / thay đổi tài liệu</summary>${formHtml}</details>` : formHtml) : ""}
      </div>`;
    }

    function shiftRequestControls(session) {
      const caps = session.quyenYeuCau || {};
      const rows = [];
      if (caps.coTheDoiLich) {
        rows.push(
          `<div class="tp-row">${button("Yêu cầu đổi lịch", "reschedule", session.id)}</div>`,
        );
      }
      if (caps.coTheChinhCong) {
        rows.push(
          `<div class="tp-row">${button("Yêu cầu chỉnh công", "correction", session.id)}</div>`,
        );
      }
      if (caps.lyDoKhoa) {
        rows.push(
          `<p class="tp-muted" style="margin:8px 0 0">${escape(caps.lyDoKhoa)}</p>`,
        );
      }
      return rows.join("");
    }

    function sessionView(session) {
      const blocked = disabledSession(session);
      const presence = session.soPhutThucTe;
      const ownShiftTag =
        session.checkoutLuc || session.phanCongTrangThai === "da_day"
          ? '<span class="tag ok">Đã hoàn tất hỗ trợ</span>'
          : session.checkinLuc
            ? '<span class="tag i">Đang hỗ trợ (chưa Check-out)</span>'
            : '<span class="tag w">Chưa Check-in</span>';
      const metaRows = [
        [text.sessionStatusRowLabel, tag(session.trangThai)],
        ...(cfg.useAssignmentDoneStatus
          ? [["Trạng thái của bạn", ownShiftTag]]
          : []),
        ...(cfg.showClassType
          ? [["Loại lớp", classTypeTag(session.loaiLop) || "—"]]
          : []),
        ...(session.checkinLuc
          ? [
              ["Check-in", datetime(session.checkinLuc)],
              ...(session.checkoutLuc ? [["Check-out", datetime(session.checkoutLuc)]] : []),
              ...(presence !== null && presence !== undefined ? [["Hiện diện", `${formatHours(presence)} giờ`]] : []),
              ["Giờ tính công", workMinutes(session)],
              [
                "Đi trễ",
                Number(session.checkinTre)
                  ? tag("cho_duyet", "Đi trễ").replace("Chờ xử lý", "Đi trễ")
                  : tag("hop_le", "Đúng giờ").replace("Hợp lệ", "Đúng giờ"),
              ],
            ]
          : [["Chấm công", '<span class="tag w">Chưa Check-in</span>']]),
        ["Kỳ công", tag(session.kyCong)],
      ];
      const schedStart = `${session.ngay} ${(session.gioBatDau || "00:00:00").slice(0, 8)}`;
      const schedEnd = `${session.ngay} ${(session.gioKetThuc || "00:00:00").slice(0, 8)}`;
      const checkinRaw = session.checkinLuc
        ? String(session.checkinLuc).replace("T", " ").slice(0, 19)
        : "";
      const outsideScheduleNotice =
        checkinRaw &&
        !session.checkoutLuc &&
        (checkinRaw >= schedEnd || checkinRaw < schedStart)
          ? `<p class="tp-muted" style="margin:10px 0 0;padding:8px 10px;border-radius:8px;background:var(--warn-ll);color:var(--warn);border:1px solid var(--warn-l)">Check-in ngoài khung lịch (${time(session.gioBatDau)}–${time(session.gioKetThuc)}). Chỉ thời gian trong khung lịch được tính công; vui lòng bấm <b>Check-out</b> khi kết thúc.</p>`
          : "";
      const bannerMeta = `${date(session.ngay)} · ${time(session.gioBatDau)}–${time(session.gioKetThuc)}${cfg.showClassType && session.loaiLop ? " · " + escape(CLASS_TYPE_LABELS[session.loaiLop] || session.loaiLop) : ""}${session.loai === "bu" ? " · Học bù" : ""}`;
      const mainTeacherMeta = session.tenGiaoVienChinh
        ? ` · GV chính: ${escape(session.tenGiaoVienChinh)}`
        : "";
      const logAllowed = canOpenLog(session);
      const nowServer = state.workspace?.serverNow || "";
      const beforeShiftStart =
        Boolean(nowServer) && nowServer < schedStart && !session.checkinLuc;
      const logLockNote = logAllowed
        ? ""
        : ["huy", "doi"].includes(session.trangThai)
          ? '<p class="tp-muted tp-log-lock-hint">Ca học đã hủy hoặc đổi lịch nên không mở Sổ buổi học.</p>'
          : beforeShiftStart
            ? `<p class="tp-muted tp-log-lock-hint">Ca học chưa bắt đầu (${date(session.ngay)} · ${time(session.gioBatDau)}–${time(session.gioKetThuc)}). Cần <b>Check-in</b> khi vào ca để mở Sổ buổi học.</p>`
            : '<p class="tp-muted tp-log-lock-hint">Cần bấm <b>Check-in</b> vào ca học trước khi mở Sổ buổi học.</p>';
      return (
        head(
          screens.session,
          "",
          button("← Lịch học", "tab", "schedule") +
            button("Tải lại", "reload-session"),
        ) +
        `<div class="tp-session-banner"><p>${bannerMeta}</p><h2>${escape(session.tenLop)}</h2><p>${escape(session.maLop)} · ${escape(formatPlaceWithRoom(session, cfg.placeDetailFallback || "Trực tuyến"))}${mainTeacherMeta}</p><div class="tp-actions">${button("Check-in", "checkin", session.id, "p", blocked || Boolean(session.checkinLuc) || isSessionDone(session))}${button("Check-out", "checkout", session.id, "", blocked || !session.checkinLuc || Boolean(session.checkoutLuc))}${isOnlineSession(session) ? link(session.linkHoc, "Vào lớp online") : ""}</div></div>` +
        `<div class="tp-grid"><div class="card"><h2>Chấm công</h2>${metaRows
          .map(
            ([label, value]) =>
              `<div class="tp-row"><span class="tp-muted">${label}</span><b>${value}</b></div>`,
          )
          .join(
            "",
          )}${outsideScheduleNotice}</div><div class="card"><h2>Sổ buổi học &amp; Yêu cầu</h2><p class="tp-muted">${session.hocViens.length} học viên trong ca.</p><div class="tp-row">${button(logAllowed ? (disabledSession(session) ? "Xem sổ buổi học" : "Mở sổ buổi học") : "Mở sổ buổi học", "log", session.id, "p", !logAllowed)}</div>${logLockNote}${shiftRequestControls(session)}</div></div>` +
        materialCard(session)
      );
    }

    const isAbsentStatus = (status) =>
      status === "vang_co_phep" || status === "vang_khong_phep";

    function syncStudentAttendanceRow(studentEl) {
      const form = studentEl?.closest(`#${p}-log-form`);
      if (!studentEl || !form) return;
      const hvId = studentEl.dataset.student;
      const canGrade = form.dataset.canGrade === "1";
      const att =
        studentEl.querySelector(`[name="attendance-${hvId}"]`)?.value || "";
      const absent = isAbsentStatus(att);
      const scoreEl = studentEl.querySelector(`[name="score-${hvId}"]`);
      const levelEl = studentEl.querySelector(`[name="level-${hvId}"]`);
      const attitudeEl = studentEl.querySelector(`[name="attitude-${hvId}"]`);
      const commentEl = studentEl.querySelector(`[name="comment-${hvId}"]`);
      const hintEl = studentEl.querySelector("[data-absent-hint]");
      const badgeEl = studentEl.querySelector("[data-student-badge]");
      if (absent) {
        for (const ctrl of [scoreEl, levelEl, attitudeEl, commentEl]) {
          if (ctrl) {
            ctrl.value = "";
            ctrl.disabled = true;
          }
        }
      } else {
        if (levelEl) levelEl.disabled = false;
        if (attitudeEl) attitudeEl.disabled = false;
        if (scoreEl) scoreEl.disabled = !canGrade;
        if (commentEl) commentEl.disabled = !canGrade;
      }
      if (hintEl) hintEl.hidden = !absent;
      if (badgeEl) {
        const attMap = {
          co_mat: ["Có mặt", "ok"],
          di_tre: ["Đi trễ", "w"],
          vang_co_phep: ["Vắng có phép", "w"],
          vang_khong_phep: ["Vắng không phép", "r"],
        };
        const [lbl, tone] = attMap[att] || ["Chưa điểm danh", ""];
        const scoreVal = !absent && scoreEl && scoreEl.value !== "" ? ` · ${scoreEl.value}/10` : "";
        badgeEl.innerHTML = `<span class="tag ${tone}">${escape(lbl + scoreVal)}</span>`;
      }
    }

    function logView(session) {
      if (!canOpenLog(session)) {
        const canceled = ["huy", "doi"].includes(session.trangThai);
        return (
          head(
            "Sổ buổi học",
            sessionTitle(session),
            '<span class="tag w">Chưa Check-in</span>' +
              button("← Chi tiết ca", "session", session.id, "p"),
          ) +
          `<div class="card tp-log-locked">
            <div class="tp-log-locked-icon" aria-hidden="true">🔒</div>
            <h2>${canceled ? "Ca học đã hủy hoặc đổi lịch" : "Sổ buổi học chưa mở"}</h2>
            <p class="tp-muted">${
              canceled
                ? "Ca học này đã hủy hoặc đổi sang lịch khác nên không thể mở sổ buổi học."
                : `Ca học ${date(session.ngay)} (${time(session.gioBatDau)}–${time(session.gioKetThuc)}) chưa được Check-in. Vui lòng vào Chi tiết ca và bấm Check-in khi bắt đầu buổi học để mở sổ điểm danh và nhận xét.`
            }</p>
            <div class="tp-actions" style="justify-content:center;margin-top:14px">
              ${button("← Quay lại Chi tiết ca", "session", session.id, "p")}
              ${button("Về Lịch dạy", "tab", "schedule")}
            </div>
          </div>`
        );
      }
      const writable = !disabledSession(session) && Boolean(session.checkinLuc);
      const attendanceOptions = {
        "": "Chọn điểm danh",
        co_mat: "Có mặt",
        di_tre: "Đi trễ",
        vang_co_phep: "Vắng có phép",
        vang_khong_phep: "Vắng không phép",
      };
      const prevList = Array.isArray(session.danhSachBaiTapTruoc)
        ? session.danhSachBaiTapTruoc
        : [];
      const savedHwId =
        session.hocViens.find((s) => s.baiTapId)?.baiTapId || null;
      const selectedPrev =
        prevList.find((item) => String(item.id) === String(savedHwId)) ||
        prevList[0] ||
        null;
      const activeHomeworkId = selectedPrev?.id ?? savedHwId ?? "";
      const canGrade = Boolean(activeHomeworkId);
      const prevHomeworkBox = prevList.length
        ? `<div class="tp-prev-homework">
            ${
              prevList.length > 1
                ? select(
                    "Bài tập về nhà buổi trước cần chấm",
                    "baiTapChamId",
                    Object.fromEntries(
                      prevList.map((item) => [
                        item.id,
                        `${item.tieuDe} · Buổi ${date(item.ngayBuoiHoc)}`,
                      ]),
                    ),
                    activeHomeworkId,
                  )
                : `<input type="hidden" name="baiTapChamId" value="${escape(activeHomeworkId)}">
                 <div><span class="tag i">Bài tập buổi trước · ${date(selectedPrev.ngayBuoiHoc)}</span>
                 <b style="display:block;margin-top:6px">${escape(selectedPrev.tieuDe)}</b>
                 ${selectedPrev.noiDung ? `<p class="tp-muted" style="margin:4px 0 0">${escape(selectedPrev.noiDung)}</p>` : ""}</div>`
            }
            <div class="tp-actions" style="margin-top:8px" data-prev-hw-link>${link(selectedPrev?.fileDeBaiUrl, "Xem đề bài buổi trước")}</div>
          </div>`
        : savedHwId
          ? `<input type="hidden" name="baiTapChamId" value="${escape(savedHwId)}"><p class="tp-muted">Đang hiển thị kết quả chấm bài tập đã lưu của buổi học này.</p>`
          : '<div class="tp-empty">Chưa có bài tập về nhà từ buổi học trước để chấm. Bạn vẫn có thể điểm danh và ghi nhận xét buổi học.</div>';

      const materialHeader = cfg.canEditMaterial
        ? `<div class="row-b"><span class="tp-muted"><b>Tài liệu buổi học</b></span>${button("Quản lý tệp", "session", session.id)}</div>`
        : '<span class="tp-muted"><b>Tài liệu buổi học (chỉ xem)</b></span>';
      const autoOpen = session.hocViens.length <= 2;
      const attMap = {
        co_mat: ["Có mặt", "ok"],
        di_tre: ["Đi trễ", "w"],
        vang_co_phep: ["Vắng có phép", "w"],
        vang_khong_phep: ["Vắng không phép", "r"],
      };

      return (
        head(
          "Sổ buổi học",
          sessionTitle(session),
          (session.checkinLuc ? '<span class="tag ok">Đã Check-in</span>' : '<span class="tag w">Chưa Check-in</span>') +
            button("← Chi tiết ca", "session", session.id) +
            button("Tải lại", "reload-session"),
        ) +
        `${!writable ? `<div class="card tp-muted">${disabledSession(session) ? "Ca học hiện chỉ được xem." : "Check-in để ghi sổ buổi học."} ${button(text.viewShiftBtn, "session", session.id)}</div>` : ""}
        <form id="${p}-log-form" data-can-grade="${canGrade ? "1" : "0"}" novalidate><fieldset ${writable ? "" : "disabled"} style="border:0;min-width:0">
        <div class="card"><h2>Nội dung buổi học</h2>${field("Chủ đề bài học *", "chuDe", session.chuDeBaiHoc || "", "text", 'required maxlength="255"')}${textarea("Nội dung đã giảng dạy", "noiDung", session.noiDungBaiHoc || "", 15000)}
          <div style="margin-top:12px;padding-top:10px;border-top:1px solid var(--bd)">
            ${materialHeader}
            ${materialSummary(session)}
          </div>
        </div>
        <div class="card"><div class="row-b tp-log-sec-head"><h2>Điểm danh &amp; Nhận xét (${session.hocViens.length} học viên)</h2>${writable && session.hocViens.length >= 2 ? '<button type="button" class="btn sm tp-ai-btn" data-action="suggest-all-comments">✨ Gợi ý cả lớp</button>' : ""}</div>
        ${prevList.length || savedHwId ? prevHomeworkBox : '<p class="tp-muted" style="margin:0 0 8px">Chưa có bài tập buổi trước để chấm điểm — vẫn có thể điểm danh và ghi nhận xét.</p>'}
        <div class="tp-students" style="margin-top:12px">${
          session.hocViens
            .map(
              (student) => {
                const absent = isAbsentStatus(student.trangThaiDiemDanh);
                const gradeDisabled = !canGrade || absent;
                const [attLbl, attTone] = attMap[student.trangThaiDiemDanh] || ["Chưa điểm danh", ""];
                const scoreSuffix = !absent && canGrade && student.diemBaiTapGiay != null && student.diemBaiTapGiay !== "" ? ` · ${student.diemBaiTapGiay}/10` : "";
                return `<details class="tp-student" data-student="${student.hocVienId}" ${autoOpen ? "open" : ""}>
          <summary><span><b>${escape(student.hoTen)}</b>${Number(student.coHocBu) === 1 ? ' <span class="tag purple">Học bù</span>' : ""}</span><span style="display:inline-flex;align-items:center;gap:8px"><span data-student-badge><span class="tag ${attTone}">${escape(attLbl + scoreSuffix)}</span></span><span class="tp-student-arrow" aria-hidden="true">⌄</span></span></summary>
          <div class="tp-student-fields"><div class="tp-form-grid">
            ${select("Điểm danh *", "attendance-" + student.hocVienId, attendanceOptions, student.trangThaiDiemDanh).replace("<select ", "<select required ")}
            ${canGrade ? field("Điểm bài tập / 10", "score-" + student.hocVienId, !gradeDisabled ? (student.diemBaiTapGiay ?? "") : "", "number", 'min="0" max="10" step="0.01"' + (!gradeDisabled ? "" : ' disabled placeholder="Học viên vắng"')) : ""}
            ${select("Mức tiếp thu", "level-" + student.hocVienId, { "": "Chưa đánh giá", 1: "1 / 5", 2: "2 / 5", 3: "3 / 5", 4: "4 / 5", 5: "5 / 5" }, absent ? "" : student.mucTiepThu).replace("<select ", absent ? "<select disabled " : "<select ")}
            ${select("Thái độ", "attitude-" + student.hocVienId, { "": "Chưa đánh giá", tot: "Tốt", kha: "Khá", trung_binh: "Trung bình", can_cai_thien: "Cần cải thiện" }, absent ? "" : student.thaiDo).replace("<select ", absent ? "<select disabled " : "<select ")}
            <div class="full" data-absent-hint ${absent ? "" : "hidden"}><small class="tp-muted" style="color:var(--warn)">Vắng mặt — bỏ qua chấm điểm, tiếp thu và thái độ.</small></div>
            ${writable ? `<div class="full tp-ai-bar" data-ai-bar="${student.hocVienId}"><div class="tp-ai-head"><span class="tp-ai-label">✨ Trợ lý nhận xét</span><span class="tp-ai-status" data-ai-status="${student.hocVienId}" hidden></span></div><div class="tp-ai-controls"><input type="text" class="tp-ai-hint" data-ai-hint="${student.hocVienId}" maxlength="300" placeholder="Nhập ý chính (VD: nắm chắc lý thuyết, hay nhầm dấu trừ, cần luyện thêm bài tập)..." aria-label="Ghi chú nhanh của giáo viên để tạo nhận xét chi tiết"><select class="tp-ai-tone" data-ai-tone="${student.hocVienId}" aria-label="Giọng văn gợi ý"><option value="chuan">Chuẩn mực</option><option value="khich_le">Khích lệ</option><option value="chi_tiet">Chi tiết</option></select><button type="button" class="btn sm tp-ai-btn" data-action="suggest-comment" data-id="${student.hocVienId}">Gợi ý nhận xét</button></div></div>` : ""}
            ${canGrade ? `<div class="full">${!gradeDisabled ? textarea("Nhận xét bài tập", "comment-" + student.hocVienId, student.nhanXetBaiTap || "", 255) : `<label>Nhận xét bài tập<textarea name="comment-${student.hocVienId}" rows="2" maxlength="255" disabled placeholder="Học viên vắng"></textarea></label>`}</div>` : ""}
            ${textarea("Nhận xét buổi học", "note-" + student.hocVienId, student.nhanXetBuoiHoc || "", 10000, 4)}
            ${textarea("Hướng cải thiện", "improve-" + student.hocVienId, student.huongCaiThien || "", 10000, 4)}
          </div></div></details>`;
              },
            )
            .join("") || empty("Ca học chưa có học viên.")
        }</div></div>
        <div class="tp-log-progress" data-log-progress role="status" aria-live="polite" ${writable ? "" : "hidden"}></div>
        <p class="tp-error" data-form-error role="alert" hidden></p><div class="tp-log-footer"><button class="btn p" type="submit" name="saveMode" value="save">Lưu sổ</button><button class="btn" type="submit" name="saveMode" value="checkout" ${session.checkoutLuc ? "disabled" : ""}>Lưu &amp; Check-out</button></div></fieldset></form>`
      );
    }

    function availabilityCalendar() {
      const slotsAll = Array.isArray(state.workspace?.profile?.lichRanhs)
        ? state.workspace.profile.lichRanhs
        : [];
      const weekdays = [
        [2, "Thứ 2"],
        [3, "Thứ 3"],
        [4, "Thứ 4"],
        [5, "Thứ 5"],
        [6, "Thứ 6"],
        [7, "Thứ 7"],
        [8, "CN"],
      ];
      const cells = weekdays
        .map(([weekday, label]) => {
          const slots = slotsAll
            .filter((slot) => Number(slot.thu) === weekday)
            .sort((a, b) => String(a.gioBatDau).localeCompare(String(b.gioBatDau)));
          const entries = slots
            .map(
              (slot) =>
                `<button type="button" class="ses-card tp-free-slot" data-action="edit-availability" data-id="${slot.id}" style="padding:8px 10px;text-align:center"><b class="sc-code" style="font-size:12.5px">${time(slot.gioBatDau)}–${time(slot.gioKetThuc)}</b></button>`,
            )
            .join("");
          return `<div class="cal-day-col"><div class="cal-col-head"><div class="d-name">${label}</div></div><div class="cal-col-body" style="min-height:130px">${entries || '<div class="cal-col-empty">—</div>'}${button("+ Thêm", "add-availability", weekday, "tp-add-free")}</div></div>`;
        })
        .join("");
      return `<section data-availability-calendar aria-label="Lịch rảnh hàng tuần"><div class="pg-head" style="margin-top:8px"><div><h2>Lịch rảnh hàng tuần</h2><p class="sub">Bấm vào khung giờ để sửa hoặc xóa.</p></div>${button("+ Thêm lịch rảnh", "add-availability", "", "p")}</div><div class="cal-box"><div class="tp-calendar-scroll"><div class="cal-week-grid">${cells}</div></div></div></section>`;
    }

    function availabilitySummary() {
      const slotsAll = Array.isArray(state.workspace?.profile?.lichRanhs)
        ? state.workspace.profile.lichRanhs
        : [];
      const weekdays = [
        [2, "Thứ 2"],
        [3, "Thứ 3"],
        [4, "Thứ 4"],
        [5, "Thứ 5"],
        [6, "Thứ 6"],
        [7, "Thứ 7"],
        [8, "Chủ nhật"],
      ];
      const grouped = weekdays
        .map(([weekday, label]) => {
          const list = slotsAll
            .filter((s) => Number(s.thu) === weekday)
            .sort((a, b) => String(a.gioBatDau).localeCompare(String(b.gioBatDau)))
            .map((s) => `${time(s.gioBatDau)}–${time(s.gioKetThuc)}`);
          return list.length ? `<div class="item"><span>${label}</span><b>${escape(list.join(", "))}</b></div>` : "";
        })
        .filter(Boolean)
        .join("");
      return `<div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--g200)">
        <div class="row-b" style="margin-bottom:8px"><b>Lịch rảnh hàng tuần</b>${button("Quản lý lịch rảnh", "goto-availability")}</div>
        ${grouped || '<p class="tp-muted">Chưa đăng ký lịch rảnh.</p>'}
      </div>`;
    }

    function shortCode(code) {
      const s = String(code || "");
      return s.length > 11 ? `${s.slice(0, 7)}…${s.slice(-3)}` : s;
    }

    function classes() {
      const headers = [
        "Lớp · Khóa học",
        "Môn · Khối",
        "Lịch học",
        "Sĩ số",
        "Trạng thái",
        "Thao tác",
      ];
      return (
        head(screens.myclasses, text.classesSubtitle) +
        `<div class="card">${table(
          headers,
          state.workspace.classes.map(
            (item) =>
              `<tr><td><b>${escape(item.maLop)}</b>${cfg.showClassType ? " " + classTypeTag(item.loaiLop) : ""}<br><small>${escape(item.tenLop)}${item.tenKhoa ? " · " + escape(item.tenKhoa) : ""}</small></td><td>${escape(item.tenMon)} · ${escape(item.tenCapLop)}</td><td>${item.lichHocs.map((slot) => `${Number(slot.thu) === 8 ? "CN" : "T" + slot.thu} ${time(slot.gioBatDau)}–${time(slot.gioKetThuc)}`).join("<br>") || "Chưa có lịch"}</td><td><b>${item.siSo}</b></td><td>${tag(item.trangThai)}</td><td class="act-col"><div class="act-row">${button("Lịch", "class-schedule", item.id)}${button("Học viên", "roster", item.id)}</div></td></tr>`,
          ),
        )}</div>` +
        availabilityCalendar()
      );
    }

    function recruit() {
      const availableOpenings = state.shiftOpenings.filter(
        (item) => item.trangThai === "dang_mo" && !item.donCuaToi,
      );
      const myShiftApps = state.shiftOpenings.filter((item) => item.donCuaToi);
      const validTabs = cfg.hasProposals
        ? ["openings", "proposals", "opportunities", "myapps"]
        : ["openings", "myapps"];
      if (!validTabs.includes(state.recruitTab)) state.recruitTab = "openings";
      const active = state.recruitTab;

      const tabBtn = (key, label, count) =>
        `<button type="button" class="ec-tab ${active === key ? "on" : ""}" data-action="recruit-tab" data-id="${key}">${escape(label)} <span class="ec-count ${count ? "" : ""}">${count}</span></button>`;

      const tabsBar = `<div class="ec-tabs" role="tablist">
        ${tabBtn("openings", "Ca đang mở", availableOpenings.length)}
        ${cfg.hasProposals ? tabBtn("proposals", "Đề xuất ghép lớp", state.proposals.length) : ""}
        ${cfg.hasProposals ? tabBtn("opportunities", "Nhu cầu mới", state.opportunities.length) : ""}
        ${tabBtn("myapps", "Đơn của tôi", myShiftApps.length)}
      </div>`;

      let paneHtml = "";
      if (active === "openings") {
        paneHtml = table(
          [
            "Đề xuất · Lớp",
            "Ca học · Địa điểm",
            "Yêu cầu",
            "Điều kiện",
            "Thao tác",
          ],
          availableOpenings.map((item) => {
            const place =
              item.hinhThuc === "online"
                ? "Trực tuyến"
                : `${item.tenCoSo || item.diaDiem || "Trực tiếp"}${item.phongHoc ? " · " + item.phongHoc : ""}${item.tenKhuVuc ? " · " + item.tenKhuVuc : ""}`;
            const statusCell = item.duDieuKien
              ? '<span class="tag ok">Đủ điều kiện</span>'
              : `<span class="tag r">Chưa đủ ĐK</span><span class="tp-elig-note">${escape((item.lyDoKhongDuDieuKien || []).join(" "))}</span>`;
            const quotaNote = cfg.role === "TRO_GIANG" ? `<small>Chỉ tiêu: ${item.soDaDuyet}/${item.soLuong}</small><br>` : "";
            const reqText = item.yeuCau || text.defaultShiftRequirement || "—";
            return `<tr>
              <td><b>${escape(item.maLop)}</b> · <span class="code-short">${escape(item.maDeXuat)}</span>${cfg.showClassType ? " " + classTypeTag(item.loaiLop) : ""}<br><small>${escape(item.tenMon)} · ${escape(item.tenCapLop)}</small></td>
              <td><b>${date(item.ngay)}</b> <small>${time(item.gioBatDau)}–${time(item.gioKetThuc)}</small><br><small>${escape(place)}</small></td>
              <td>${quotaNote}<span class="clamp-2">${escape(reqText)}</span></td>
              <td>${statusCell}</td>
              <td class="act-col">${button(text.applyShiftBtn, "apply-shift", item.id, "p", !item.duDieuKien)}</td>
            </tr>`;
          }),
          text.emptyOpenShifts,
        );
      } else if (active === "proposals" && cfg.hasProposals) {
        paneHtml = table(
          [
            "Đề xuất · Yêu cầu",
            "Học viên",
            "Môn · Lịch học",
            "Phản hồi bạn",
            "Phụ huynh",
            "Thao tác",
          ],
          state.proposals.map((proposal) => {
            const pending =
              proposal.ttNhanSu === "cho" &&
              !["huy", "da_chot"].includes(proposal.trangThaiYeuCau);
            return `<tr><td><b class="code-short" title="${escape(proposal.maYc)}">${escape(shortCode(proposal.maYc))}</b> <small>DX-${proposal.id}</small>${proposal.ghiChu ? `<br><small class="clamp-2">${escape(proposal.ghiChu)}</small>` : ""}</td><td>${escape(proposal.tenHocVien || proposal.hoTenLienHe || "—")}</td><td><b>${escape(proposal.tenMon)} · ${escape(proposal.tenCapLop)}</b><br><small>${(proposal.lichYeuCau || []).map((slot) => `${Number(slot.thu) === 8 ? "CN" : "T" + slot.thu} ${time(slot.gioBatDau)}–${time(slot.gioKetThuc)}`).join(", ")}${proposal.tenKhuVuc ? " · " + escape(proposal.tenKhuVuc) : ""}</small></td><td>${tag(proposal.ttNhanSu)}${proposal.lyDoTuChoiNhanSu ? `<br><small>${escape(proposal.lyDoTuChoiNhanSu)}</small>` : ""}</td><td>${tag(proposal.ttPhuHuynh)}</td><td class="act-col">${pending ? `<div class="act-row">${button("Đồng ý", "accept", proposal.id, "p")}${button("Từ chối", "reject", proposal.id)}</div>` : `<small>${escape(proposal.maLop || (proposal.trangThaiYeuCau === "da_chot" ? "Đã chốt" : "Đã ghi nhận"))}</small>`}</td></tr>`;
          }),
          "Chưa có đề xuất ghép lớp nào.",
        );
      } else if (active === "opportunities" && cfg.hasProposals) {
        paneHtml = table(
          [
            "Yêu cầu · Môn · Khối",
            "Hình thức · Khu vực",
            "Lịch học",
            "Mục tiêu",
            "Thao tác",
          ],
          state.opportunities.map(
            (item) =>
              `<tr><td><b class="code-short" title="${escape(item.maYc)}">${escape(shortCode(item.maYc))}</b>${cfg.showClassType ? " " + classTypeTag(item.loaiLopMongMuon) : ""}<br><small>${escape(item.tenMon)} · ${escape(item.tenCapLop)}</small></td><td>${item.hinhThuc === "online" ? "Trực tuyến" : item.hinhThuc === "offline" ? "Trực tiếp" : "Linh hoạt"}<br><small>${escape(item.tenKhuVuc || "—")}</small></td><td>${item.lichYeuCau.map((slot) => `${Number(slot.thu) === 8 ? "CN" : "T" + slot.thu} ${time(slot.gioBatDau)}–${time(slot.gioKetThuc)}`).join("<br>")}</td><td><span class="clamp-2">${escape(item.mucTieu || "—")}</span></td><td class="act-col">${button(text.applyOppBtn, "apply", item.id, "p")}</td></tr>`,
          ),
          text.emptyOpportunities,
        );
      } else {
        paneHtml = table(
          [
            "Đề xuất · Lớp",
            "Ca học",
            "Lời nhắn",
            "Trạng thái · Kết quả",
            "Thao tác",
          ],
          myShiftApps.map((item) => {
            const mine = item.donCuaToi;
            const resultNote =
              mine.trangThai === "da_duyet"
                ? "Đã phân công lên lịch."
                : mine.trangThai === "tu_choi"
                  ? `Từ chối: ${mine.lyDoTuChoi || "Chưa đạt."}`
                  : "Chờ Giáo vụ duyệt.";
            return `<tr>
              <td><b>${escape(item.maLop)}</b> · <span class="code-short">${escape(item.maDeXuat)}</span>${cfg.showClassType ? " " + classTypeTag(item.loaiLop) : ""}<br><small>${escape(item.tenMon)} · ${escape(item.tenCapLop)}</small></td>
              <td><b>${date(item.ngay)}</b><br><small>${time(item.gioBatDau)}–${time(item.gioKetThuc)}</small></td>
              <td><span class="clamp-2">${escape(mine.ghiChu || "—")}</span></td>
              <td>${tag(mine.trangThai)} <small>${datetime(mine.duyetLuc || mine.createdAt)}</small><br><small>${escape(resultNote)}</small></td>
              <td class="act-col">${mine.trangThai === "da_duyet" ? button("Xem ca", "session", item.buoiHocId, "p") : "—"}</td>
            </tr>`;
          }),
          "Bạn chưa gửi đơn ứng tuyển ca nào.",
        );
      }

      return (
        head(screens.recruit, text.recruitSubtitle) +
        `<div class="card ec-shell">${tabsBar}<div class="ec-pane">${paneHtml}</div></div>`
      );
    }

    function requests() {
      const rows = state.workspace.requests.filter(
        (request) => !state.requestFilter || request.loai === state.requestFilter,
      );
      return (
        head(
          screens.requests,
          text.requestsSubtitle,
          button("+ Làm đơn mới", "request", "", "p"),
        ) +
        `<div class="card"><div class="tp-toolbar">${select("Loại yêu cầu", "request-filter", cfg.requestFilterOptions, state.requestFilter)}</div>${
          cfg.hasProposals && state.requestFilter === "xin_lop"
            ? table(
                [
                  "Mã",
                  "Yêu cầu học",
                  "Phản hồi của bạn",
                  "Phụ huynh",
                  "Lớp đã xếp",
                ],
                state.proposals.map(
                  (proposal) =>
                    `<tr><td>DX-${proposal.id}</td><td><span class="code-short" title="${escape(proposal.maYc)}">${escape(shortCode(proposal.maYc))}</span></td><td>${tag(proposal.ttNhanSu)}</td><td>${tag(proposal.ttPhuHuynh)}</td><td>${escape(proposal.maLop || "—")}</td></tr>`,
                ),
              )
            : table(
                [
                  "Đơn · Loại",
                  "Lớp · Buổi",
                  "Nội dung",
                  "Trạng thái · Ngày gửi",
                  "Phản hồi",
                ],
                rows.map(
                  (request) =>
                    `<tr><td><b class="code-short">${escape(request.ma)}</b><br><small>${escape(labels[request.loai] || request.loai)}</small></td><td><b>${escape(request.maLop)}</b><br><small>${date(request.ngay)}</small></td><td><span class="clamp-2" title="${escape(request.lyDo || "")}">${escape(request.lyDo)}</span></td><td>${tag(request.trangThai)}<br><small>${datetime(request.createdAt)}</small></td><td><span class="clamp-2">${escape(request.phanHoi || "—")}</span></td></tr>`,
                ),
              )
        }</div>`
      );
    }

    function paysheet() {
      const sessions = state.workspace.sessions.filter((session) =>
        session.ngay.startsWith(state.month),
      );
      const minutes = sessions
        .filter((session) => session.trangThaiCong !== "tu_choi")
        .reduce((sum, session) => sum + Number(session.soPhutTinhCong || 0), 0);
      const period = periodStatus(state.month);
      const fmtCheckRange = (session) => {
        if (!session.checkinLuc) return "—";
        const inTime = session.checkinLuc.slice(11, 16);
        if (!session.checkoutLuc) return `${inTime} – …`;
        const sameDay = session.checkinLuc.slice(0, 10) === session.checkoutLuc.slice(0, 10);
        return sameDay
          ? `${inTime} – ${session.checkoutLuc.slice(11, 16)}`
          : `${datetime(session.checkinLuc)}<br>${datetime(session.checkoutLuc)}`;
      };
      return (
        head(screens.paysheet, "", button("In bảng công", "print")) +
        `<div class="card"><div class="tp-toolbar" style="align-items:center">${field("Tháng", "timesheet-month", state.month, "month", "required")}<div class="row" style="gap:8px;flex-wrap:wrap"><span class="tag ok">${formatHours(minutes)} giờ</span><span class="tag i">${sessions.filter((session) => session.checkoutLuc).length} ca hoàn tất</span><span>Kỳ công: ${tag(period)}</span></div></div>${table(
          [
            "Lớp · Ngày giờ",
            "Check-in / Out",
            "Giờ công",
            "Đi trễ",
            "Trạng thái",
            "Thao tác",
          ],
          sessions.map(
            (session) =>
              `<tr><td><b>${escape(session.maLop)}</b> · ${date(session.ngay)}<br><small>${time(session.gioBatDau)}–${time(session.gioKetThuc)}</small></td><td><small>${fmtCheckRange(session)}</small></td><td><b>${workMinutes(session)}</b>${session.soPhutThucTe != null ? `<br><small>Hiện diện: ${formatHours(session.soPhutThucTe)} giờ</small>` : ""}</td><td>${session.checkinLuc ? (Number(session.checkinTre) ? tag("cho_duyet", "Đi trễ").replace("Chờ xử lý", "Đi trễ") : tag("hop_le", "Đúng giờ").replace("Hợp lệ", "Đúng giờ")) : "—"}</td><td>${tag(session.trangThaiCong)}</td><td class="act-col"><div class="act-row">${button("Xem ca", "session", session.id)}${session.quyenYeuCau?.coTheChinhCong ? button("Điều chỉnh", "correction", session.id) : ""}</div></td></tr>`,
          ),
        )}</div>`
      );
    }

    async function render() {
      const version = ++renderVersion;
      menu(false);
      document.querySelectorAll(`#${p}-nav [data-id]`).forEach((item) => {
        const active =
          item.dataset.id ===
          (["session", "log"].includes(state.tab) ? "schedule" : state.tab);
        item.classList.toggle("on", active);
        if (active) item.setAttribute("aria-current", "page");
        else item.removeAttribute("aria-current");
      });
      if (["session", "log"].includes(state.tab)) {
        if (!state.sessionId) {
          content.innerHTML =
            head(
              screens[state.tab],
              "",
              button("← Thời khóa biểu", "tab", "schedule", "p"),
            ) +
            `<div class="card">${empty("Vui lòng chọn một ca trên thời khóa biểu để xem chi tiết và thực hiện Check-in / Check-out.")}</div>`;
          return;
        }
        content.innerHTML =
          head(screens[state.tab]) + '<div class="card">Đang tải ca học…</div>';
        try {
          const detail = await api(`${ep.sessions}/${state.sessionId}`);
          if (version !== renderVersion) return;
          state.detail = detail;
          content.innerHTML =
            state.tab === "log" ? logView(detail) : sessionView(detail);
          if (state.tab === "log") updateLogProgressBar();
        } catch (error) {
          if (version === renderVersion)
            content.innerHTML =
              head(screens[state.tab]) +
              `<div class="tp-error" role="alert">${escape(error.message)} ${button("Thử lại", "reload-session")}</div>`;
        }
        return;
      }
      const views = {
        dash: dashboard,
        schedule,
        myclasses: classes,
        recruit,
        requests,
        paysheet,
      };
      content.innerHTML = views[state.tab]();
    }

    function cleanStudentLabel(name) {
      return String(name || "")
        .replace(/\s*\[[^\]]*\]\s*/g, " ")
        .replace(/\s+/g, " ")
        .trim() || "Học viên";
    }

    function formatNameList(names) {
      if (names.length <= 2) return names.join(", ");
      return `${names.slice(0, 2).join(", ")} và ${names.length - 2} học viên khác`;
    }

    function inspectLogProgress() {
      const form = document.getElementById(`${p}-log-form`);
      const students = Array.isArray(state.detail?.hocViens)
        ? state.detail.hocViens
        : [];
      const result = {
        form,
        totalStudents: students.length,
        missingTopic: false,
        missingAttendance: [],
        missingComments: [],
        invalidScores: [],
        firstRequiredEl: null,
        firstCommentEl: null,
        issues: [],
      };
      if (!form) return result;
      const chuDeEl = form.elements.chuDe;
      if (!chuDeEl?.value?.trim()) {
        result.missingTopic = true;
        result.firstRequiredEl = chuDeEl;
      }
      for (const student of students) {
        const hvId = student.hocVienId;
        const label = cleanStudentLabel(student.hoTen);
        const attEl = form.elements["attendance-" + hvId];
        const scoreEl = form.elements["score-" + hvId];
        const noteEl = form.elements["note-" + hvId];
        const att = attEl?.value || "";
        if (!att) {
          result.missingAttendance.push(label);
          if (!result.firstRequiredEl) result.firstRequiredEl = attEl;
        }
        if (scoreEl && !scoreEl.disabled && scoreEl.value !== "") {
          const val = Number(scoreEl.value);
          if (Number.isNaN(val) || val < 0 || val > 10) {
            result.invalidScores.push(label);
            if (!result.firstRequiredEl) result.firstRequiredEl = scoreEl;
          }
        }
        if (!noteEl?.value?.trim()) {
          result.missingComments.push(label);
          if (!result.firstCommentEl) result.firstCommentEl = noteEl;
        }
      }
      if (result.missingTopic) {
        result.issues.push("Chưa nhập Chủ đề bài học.");
      }
      if (result.missingAttendance.length) {
        result.issues.push(
          `Chưa điểm danh cho ${result.missingAttendance.length}/${result.totalStudents} học viên (${formatNameList(result.missingAttendance)}).`,
        );
      }
      if (result.invalidScores.length) {
        result.issues.push(
          `Điểm bài tập không hợp lệ (phải từ 0 đến 10) cho: ${formatNameList(result.invalidScores)}.`,
        );
      }
      if (result.missingComments.length) {
        result.issues.push(
          `Chưa có nhận xét buổi học cho ${result.missingComments.length}/${result.totalStudents} học viên (${formatNameList(result.missingComments)}).`,
        );
      }
      return result;
    }

    function focusLogField(el) {
      if (!el) return;
      const studentCard = el.closest("details.tp-student");
      if (studentCard) studentCard.open = true;
      el.scrollIntoView({ behavior: "smooth", block: "center" });
      setTimeout(() => {
        try {
          el.focus({ preventScroll: true });
        } catch {}
      }, 60);
    }

    function updateLogProgressBar() {
      const form = document.getElementById(`${p}-log-form`);
      const bar = form?.querySelector("[data-log-progress]");
      if (!form || !bar || bar.hidden) return;
      const info = inspectLogProgress();
      const pendingParts = [];
      if (info.missingTopic) pendingParts.push("chưa nhập chủ đề");
      if (info.missingAttendance.length)
        pendingParts.push(
          `${info.missingAttendance.length}/${info.totalStudents} học viên chưa điểm danh`,
        );
      if (info.missingComments.length)
        pendingParts.push(
          `${info.missingComments.length}/${info.totalStudents} học viên chưa nhận xét`,
        );

      if (pendingParts.length) {
        bar.className = "tp-log-progress is-warn";
        bar.innerHTML = `<span class="tp-log-progress-dot" aria-hidden="true"></span><span><b>Chưa hoàn tất sổ buổi học:</b> ${escape(pendingParts.join(" · "))}.${state.dirty ? " <em>(Chưa lưu thay đổi)</em>" : ""}</span>`;
      } else if (state.dirty) {
        bar.className = "tp-log-progress is-info";
        bar.innerHTML =
          '<span class="tp-log-progress-dot" aria-hidden="true"></span><span>Đã điền đầy đủ điểm danh &amp; nhận xét — bấm <b>Lưu sổ</b> để hoàn tất.</span>';
      } else {
        bar.className = "tp-log-progress is-ok";
        bar.innerHTML =
          '<span class="tp-log-progress-dot" aria-hidden="true"></span><span>Sổ buổi học đã điền đầy đủ điểm danh &amp; nhận xét.</span>';
      }
    }

    function openLogGuardModal({
      title,
      intro,
      items = [],
      stayLabel = "Ở lại hoàn thiện",
      leaveLabel = "Rời trang không lưu",
      danger = true,
      onStay = null,
      onProceed = null,
    }) {
      pendingGuardStay = onStay;
      pendingGuardProceed = onProceed;
      const listHtml = items.length
        ? `<ul class="tp-guard-list">${items.map((item) => `<li>${escape(item)}</li>`).join("")}</ul>`
        : "";
      modal(
        title,
        `<div class="tp-guard-box">
          <p class="tp-guard-intro">${escape(intro)}</p>
          ${listHtml}
          <div class="tp-dialog-foot">
            <button type="button" class="btn sm ${danger ? "tp-btn-danger" : ""}" data-action="guard-proceed">${escape(leaveLabel)}</button>
            <button type="button" class="btn sm p" data-action="guard-stay">${escape(stayLabel)}</button>
          </div>
        </div>`,
      );
    }

    function openUnsavedLeaveModal(onLeave, leaveLabel = "Rời trang không lưu") {
      const info = inspectLogProgress();
      const items = [...info.issues];
      if (state.dirty) {
        items.push("Các nội dung vừa nhập hoặc vừa gợi ý chưa được bấm Lưu sổ.");
      }
      const unfinished =
        info.missingTopic ||
        info.missingAttendance.length > 0 ||
        info.missingComments.length > 0;
      openLogGuardModal({
        title: unfinished
          ? "Sổ buổi học chưa nhận xét xong"
          : "Sổ buổi học chưa được lưu",
        intro: unfinished
          ? "Bạn đang có các mục chưa hoàn tất trên Sổ buổi học. Nếu rời trang bây giờ, dữ liệu vừa nhập sẽ không được lưu:"
          : "Bạn đã cập nhật Sổ buổi học nhưng chưa bấm Lưu sổ. Nếu rời trang bây giờ, các thay đổi sẽ bị mất:",
        items,
        stayLabel: unfinished ? "Ở lại nhận xét tiếp" : "Ở lại để lưu sổ",
        leaveLabel,
        danger: true,
        onStay: () => focusLogField(info.firstRequiredEl || info.firstCommentEl),
        onProceed: onLeave,
      });
    }

    async function navigate(tab, sessionId, refresh = true, force = false) {
      if (!screens[tab]) tab = "dash";
      if (!force && state.dirty) {
        // Restore current hash when triggered via browser back/hashchange
        history.replaceState(null, "", `${cfg.hashRoot}${cfg.hashPrefix}${state.tab}`);
        openUnsavedLeaveModal(() => navigate(tab, sessionId, refresh, true));
        return;
      }
      menu(false);
      state.dirty = false;
      state.materialDirty = false;
      state.tab = tab;
      if (sessionId) state.sessionId = sessionId;
      history.replaceState(null, "", `${cfg.hashRoot}${cfg.hashPrefix}${tab}`);
      if (refresh) await load();
      await render();
    }

    function originScheduleHtml(session) {
      if (!session) return "";
      return `Lịch hiện tại của ca: <b>${date(session.ngay)} · ${time(session.gioBatDau)}–${time(session.gioKetThuc)}</b> · ${escape(session.maLop)} (${escape(session.tenLop || "")})`;
    }

    function requestModal(
      type = cfg.rescheduleType,
      sessionId = state.sessionId,
      draftReason = null,
    ) {
      if (!cfg.requestModalOptions[type]) type = cfg.rescheduleType;
      const all = state.workspace.sessions;
      const sessions =
        type === "dieu_chinh_cong"
          ? all.filter((session) => Boolean(session.quyenYeuCau?.coTheChinhCong))
          : all.filter((session) => Boolean(session.quyenYeuCau?.coTheDoiLich));
      const selected =
        sessions.find((item) => String(item.id) === String(sessionId)) ||
        sessions[0];
      const draftKey = `${type}:${selected?.id || ""}`;
      const initialReason =
        draftReason !== null
          ? draftReason
          : (requestDrafts.byKey[draftKey] ?? requestDrafts.lastReason ?? "");
      modal(
        "Làm đơn mới",
        `<form id="${p}-request-form" data-schedule-touched=""><div class="tp-form-grid"><div class="full">${select("Loại yêu cầu", "loai", cfg.requestModalOptions, type)}</div><div class="full">${select("Ca học *", "buoiHocId", Object.fromEntries(sessions.map((session) => [session.id, sessionTitle(session)])), selected?.id ?? "")}</div>
        ${type === cfg.rescheduleType ? `<div class="tp-form-row-3 full">${field("Ngày đề xuất *", "ngayMoi", selected?.ngay || "", "date", "required")}${field("Giờ bắt đầu *", "gioBatDau", selected ? time(selected.gioBatDau) : "", "time", "required")}${field("Giờ kết thúc *", "gioKetThuc", selected ? time(selected.gioKetThuc) : "", "time", "required")}</div>` : ""}
        ${type === "dieu_chinh_cong" ? `<div class="full">${field("Check-in đề nghị *", "checkinMoi", selected?.checkinLuc || (selected ? selected.ngay + "T" + selected.gioBatDau : ""), "datetime-local", "required")}</div><div class="full">${field("Check-out đề nghị *", "checkoutMoi", selected?.checkoutLuc || (selected ? selected.ngay + "T" + selected.gioKetThuc : ""), "datetime-local", "required")}</div>` : ""}
        <div class="full">${textarea("Lý do *", "lyDo", initialReason, 255)}</div></div>${!sessions.length ? empty("Chưa có ca phù hợp để gửi loại yêu cầu này.") : ""}${formFoot()}</form>`,
      );
      dialog.querySelector("[name=lyDo]").required = true;
      dialog.querySelector("[name=buoiHocId]").required = true;
      validateRequest();
    }

    function slotProblems(slots) {
      return slots.map((slot, index) => {
        if (!slot.start)
          return { field: "start", message: "Vui lòng nhập giờ bắt đầu." };
        if (!slot.end)
          return { field: "end", message: "Vui lòng nhập giờ kết thúc." };
        if (!validTime(slot.start))
          return {
            field: "start",
            message: "Giờ bắt đầu cần có dạng HH:mm, từ 00:00 đến 23:59.",
          };
        if (!validTime(slot.end))
          return {
            field: "end",
            message: "Giờ kết thúc cần có dạng HH:mm, từ 00:00 đến 23:59.",
          };
        if (slot.end <= slot.start)
          return { field: "end", message: "Giờ kết thúc phải sau giờ bắt đầu." };
        const other = slots.find(
          (item, otherIndex) =>
            otherIndex !== index &&
            item.day === slot.day &&
            item.start &&
            item.end > item.start &&
            slot.start < item.end &&
            slot.end > item.start,
        );
        if (other)
          return {
            field: "end",
            message: `Khung giờ này trùng với lịch ${slot.day === 8 ? "Chủ Nhật" : "Thứ " + slot.day}, ${other.start}–${other.end}.`,
          };
        return null;
      });
    }

    function suggestFreeSlot(weekday, excludeId = "") {
      const day = Number(weekday || 2);
      const others = (state.workspace.profile.lichRanhs || [])
        .filter((item) => String(item.id) !== String(excludeId) && Number(item.thu) === day)
        .map((item) => ({ start: time(item.gioBatDau), end: time(item.gioKetThuc) }));
      const fits = (start, end) => !others.some((o) => start < o.end && end > o.start);
      const presets = [
        ["08:00", "10:00"],
        ["10:00", "12:00"],
        ["14:00", "16:00"],
        ["16:00", "18:00"],
        ["18:00", "20:00"],
        ["20:00", "22:00"],
      ];
      for (const [start, end] of presets) {
        if (fits(start, end)) return { start, end };
      }
      const pad = (mins) =>
        `${String(Math.floor(mins / 60)).padStart(2, "0")}:${String(mins % 60).padStart(2, "0")}`;
      for (let m = 7 * 60; m <= 21 * 60; m += 30) {
        const start = pad(m);
        const end = pad(m + 60);
        if (fits(start, end)) return { start, end };
      }
      return { start: "", end: "" };
    }

    function validateAvailability(showEmptyErrors = true) {
      const form = document.getElementById(`${p}-availability-form`);
      if (!form) return true;
      const slot = {
        day: Number(form.elements.thu.value),
        start: form.elements.start.value,
        end: form.elements.end.value,
      };
      const others = (state.workspace.profile.lichRanhs || [])
        .filter((item) => String(item.id) !== form.dataset.id)
        .map((item) => ({
          day: Number(item.thu),
          start: time(item.gioBatDau),
          end: time(item.gioKetThuc),
        }));
      const problem = slotProblems([slot, ...others])[0];
      form.querySelectorAll("input,select").forEach((control) => {
        control.setCustomValidity("");
        control.removeAttribute("aria-invalid");
      });
      const suppressEmpty = !showEmptyErrors && (!slot.start || !slot.end);
      if (problem && !suppressEmpty) {
        fieldError(form.elements[problem.field], problem.message);
      }
      form.querySelectorAll("[data-time24]").forEach((control) => {
        if (!problem || suppressEmpty || control.name !== problem.field)
          fieldError(control);
      });
      form.querySelector("[type=submit]").disabled =
        Boolean(problem) || form.hasAttribute("aria-busy");
      return !problem;
    }

    function refreshAvailability() {
      document
        .querySelectorAll("[data-availability-calendar]")
        .forEach((calendar) => {
          calendar.outerHTML = availabilityCalendar();
        });
    }

    function availabilityBack() {
      if (availabilityInProfile) viewProfile();
      else dialog.close();
    }

    function availabilityModal(id = "", weekday = "") {
      const slot = (state.workspace.profile.lichRanhs || []).find(
        (item) => String(item.id) === String(id),
      );
      if (id && !slot) return;
      const targetDay = Number(slot?.thu || weekday || 2);
      const suggested = slot
        ? { start: time(slot.gioBatDau), end: time(slot.gioKetThuc) }
        : suggestFreeSlot(targetDay);
      const noGapHint =
        !slot && !suggested.start
          ? '<p class="tp-muted" data-avail-hint style="color:var(--warn)">Ngày này đã phủ kín các khung gợi ý — vui lòng chọn thứ khác hoặc nhập khung giờ còn trống.</p>'
          : '<p class="tp-muted" data-avail-hint hidden></p>';
      modal(
        slot ? "Sửa lịch rảnh" : "Thêm lịch rảnh",
        `<form id="${p}-availability-form" class="tp-availability-form" data-id="${escape(id)}" data-touched=""><div class="tp-form-grid">
        <div class="full">${select("Ngày trong tuần", "thu", { 2: "Thứ Hai", 3: "Thứ Ba", 4: "Thứ Tư", 5: "Thứ Năm", 6: "Thứ Sáu", 7: "Thứ Bảy", 8: "Chủ Nhật" }, targetDay)}</div>
        ${field("Từ giờ *", "start", suggested.start, "time", "required")}
        ${field("Đến giờ *", "end", suggested.end, "time", "required")}
        </div>
        ${noGapHint}
        <p class="tp-muted">Lịch rảnh lặp lại hàng tuần vào ngày đã chọn.</p>
        <p class="tp-error" data-form-error role="alert" hidden></p>
        <div class="tp-dialog-foot">${slot ? button("Xóa lịch", "delete-availability", id, "danger") : ""}${button("Hủy", "availability-back")}<button class="btn p" type="submit">Lưu lịch rảnh</button></div></form>`,
      );
      validateAvailability(false);
    }

    function accountMenu(open) {
      const el = document.getElementById(`${p}-account-menu`);
      if (el) {
        el.hidden = !open;
        el.classList.toggle("show", open);
      }
      document
        .getElementById(`${p}-avatar`)
        ?.setAttribute("aria-expanded", String(open));
      if (open) notifPanel(false);
    }

    function viewProfile() {
      if (dialog.open) dialog.close();
      AccountUI.view();
    }

    function renderNotificationsPanel() {
      const listEl = document.getElementById(`${p}-notif-list`);
      if (!listEl || !window.ECNotif) return;
      const items = (state.notifications || []).map((n) => ({
        id: n.id,
        title: n.tieuDe,
        desc: n.noiDung || "",
        timestamp: n.createdAt,
        unread: !Number(n.daDoc),
        attrs: !Number(n.daDoc)
          ? `data-action="read" data-id="${escape(n.id)}" title="Bấm để đánh dấu đã đọc"`
          : "",
      }));
      listEl.innerHTML = window.ECNotif.renderGroupedHtml(items);
    }

    function notifPanel(open) {
      const panel = document.getElementById(`${p}-notif-panel`);
      if (!panel) return;
      if (open) {
        renderNotificationsPanel();
        accountMenu(false);
      }
      panel.classList.toggle("open", open);
      document
        .getElementById(`${p}-bell`)
        ?.setAttribute("aria-expanded", String(open));
    }

    function rosterModal(id) {
      const item = state.workspace.classes.find(
        (classroom) => String(classroom.id) === String(id),
      );
      if (!item) return;
      modal(
        "Học viên · " + item.maLop,
        table(
          ["Mã học viên", "Họ tên", "Ngày vào", "Ngày rời", "Trạng thái"],
          item.hocViens.map(
            (student) =>
              `<tr><td>${escape(student.maHv)}</td><td>${escape(student.hoTen)}</td><td>${date(student.ngayVao)}</td><td>${date(student.ngayRoi)}</td><td>${tag(student.trangThai)}</td></tr>`,
          ),
        ),
      );
    }

    async function act(action, id, element, event) {
      switch (action) {
        case "print":
          window.print();
          return;
        case "tab":
          if (id === "schedule") state.classFilter = "";
          return navigate(id);
        case "recruit-tab":
          state.recruitTab = id;
          return render();
        case "goto-availability":
          AccountUI.close();
          return navigate("myclasses");
        case "session":
          return navigate("session", id);
        case "log":
          return navigate("log", id);
        case "close":
          pendingGuardStay = null;
          pendingGuardProceed = null;
          dialog.close();
          return;
        case "guard-stay": {
          const fn = pendingGuardStay;
          pendingGuardStay = null;
          pendingGuardProceed = null;
          dialog.close();
          if (typeof fn === "function") fn();
          return;
        }
        case "guard-proceed": {
          const fn = pendingGuardProceed;
          pendingGuardStay = null;
          pendingGuardProceed = null;
          dialog.close();
          if (typeof fn === "function") await fn();
          return;
        }
        case "account":
          accountMenu(document.getElementById(`${p}-account-menu`).hidden);
          return;
        case "profile-view":
          accountMenu(false);
          await profileUpdate;
          viewProfile();
          return;
        case "profile":
          accountMenu(false);
          dialog.close();
          AccountUI.edit();
          return;
        case "week-schedule":
          state.calendarMode = "week";
          state.calendarDate = today();
          state.classFilter = "";
          return navigate("schedule");
        case "class-schedule":
          state.classFilter = String(id);
          return navigate("schedule");
        case "roster":
          rosterModal(id);
          return;
        case "request":
        case "reschedule":
          requestModal(cfg.rescheduleType, id || state.sessionId);
          return;
        case "correction":
          requestModal("dieu_chinh_cong", id);
          return;
        case "remove-material":
          if (!cfg.canEditMaterial) return;
          if (!window.confirm("Gỡ tài liệu chuẩn bị đã gắn cho buổi học này?"))
            return;
          state.detail = await api(`${ep.sessions}/${id}/material`, "delete");
          await load();
          await render();
          toast("Đã gỡ tài liệu buổi học.");
          return;
        case "add-availability":
        case "edit-availability":
          if (element.closest("[data-availability-calendar]"))
            availabilityInProfile = Boolean(
              element.closest(`#${p}-dialog,.account-dialog`),
            );
          if (element.closest(".account-dialog")) AccountUI.close();
          availabilityModal(
            action === "edit-availability" ? id : "",
            action === "add-availability" ? id : "",
          );
          return;
        case "availability-back":
          availabilityBack();
          return;
        case "delete-availability": {
          const slot = (state.workspace.profile.lichRanhs || []).find(
            (item) => String(item.id) === String(id),
          );
          if (!slot) return;
          modal(
            "Xóa lịch rảnh",
            `<form id="${p}-availability-delete-form" data-id="${escape(id)}">
            <p>Xóa khung giờ ${Number(slot.thu) === 8 ? "Chủ Nhật" : "Thứ " + slot.thu}, ${time(slot.gioBatDau)}–${time(slot.gioKetThuc)} khỏi lịch rảnh hàng tuần?</p>
            <p class="tp-error" data-form-error role="alert" hidden></p><div class="tp-dialog-foot">${button("Quay lại", "edit-availability", id)}<button type="submit" class="btn danger">Xóa lịch rảnh</button></div></form>`,
          );
          return;
        }
        case "notifications": {
          event?.stopPropagation();
          const panel = document.getElementById(`${p}-notif-panel`);
          notifPanel(!panel?.classList.contains("open"));
          return;
        }
        case "read":
          await api("/communication/notifications/" + id + "/read", "post", {});
          await load();
          return;
        case "read-all":
          await api("/communication/notifications/read-all", "post", {});
          await load();
          toast("Đã đánh dấu đọc tất cả thông báo.");
          return;
        case "reload":
          await load();
          await render();
          return;
        case "reload-session":
          if (state.tab === "log" && state.dirty) {
            openUnsavedLeaveModal(
              () => navigate(state.tab, state.sessionId, true, true),
              "Tải lại & bỏ thay đổi",
            );
            return;
          }
          return navigate(state.tab);
        case "availability-mode":
          state.availabilityMode = id;
          return refreshAvailability();
        case "availability-today":
          state.availabilityDate = today();
          return refreshAvailability();
        case "availability-pick-month":
          event.stopPropagation();
          window.ECPicker?.openMonthMenu(element, state.availabilityDate.slice(0, 7), (ym) => {
            if (!ym) return;
            state.availabilityDate = `${ym}-01`;
            refreshAvailability();
          });
          return;
        case "availability-prev":
        case "availability-next": {
          const step = action === "availability-next" ? 1 : -1;
          if (state.availabilityMode === "week")
            state.availabilityDate = addDays(state.availabilityDate, step * 7);
          else {
            const value = new Date(
              state.availabilityDate.slice(0, 7) + "-01T12:00:00Z",
            );
            value.setUTCMonth(value.getUTCMonth() + step);
            state.availabilityDate = value.toISOString().slice(0, 10);
          }
          return refreshAvailability();
        }
        case "calendar-mode":
          state.calendarMode = id;
          return render();
        case "calendar-reset":
          state.classFilter = "";
          return render();
        case "export-ics": {
          const list = (state.workspace?.sessions || []).filter(
            (session) =>
              (!state.classFilter || String(session.lopId) === state.classFilter) &&
              !["huy", "doi"].includes(session.trangThai),
          );
          const events = list
            .map((session) => ({
              uid: `ec-${p}-${session.id}-${session.ngay}@educenter.erp`,
              date: session.ngay,
              startTime: time(session.gioBatDau),
              endTime: time(session.gioKetThuc),
              summary: `${session.loai === "bu" ? "[Học bù] " : ""}${session.maLop} · ${session.tenMon}`,
              location: formatPlaceWithRoom(session, "EduCenter"),
              description: [
                `Lớp: ${session.tenLop}`,
                `Vai trò: ${text.roleName}`,
                session.chuDeBaiHoc ? `Chủ đề: ${session.chuDeBaiHoc}` : "",
                session.linkHoc ? `Link trực tuyến: ${session.linkHoc}` : "",
              ]
                .filter(Boolean)
                .join("\n"),
            }))
            .filter((ev) => ev.date && ev.startTime && ev.endTime);
          if (!events.length) {
            toast("Chưa có ca học hiệu lực để xuất lịch (.ics).");
            return;
          }
          const res = window.ECCalendarExport?.download(
            `lich-${p}-${today()}.ics`,
            events,
            `Lịch ${text.roleName} · EduCenter`,
          );
          if (res?.ok) {
            toast(`Đã xuất ${res.count} ca (${res.filename}).`);
          } else {
            toast("Không thể tạo tệp lịch (.ics).");
          }
          return;
        }
        case "calendar-today":
          state.calendarDate = today();
          return render();
        case "calendar-pick-month":
          event.stopPropagation();
          window.ECPicker?.openMonthMenu(element, state.calendarDate.slice(0, 7), (ym) => {
            if (!ym) return;
            state.calendarDate = `${ym}-01`;
            render();
          });
          return;
        case "calendar-prev":
        case "calendar-next": {
          const step = action === "calendar-next" ? 1 : -1;
          if (state.calendarMode === "week")
            state.calendarDate = addDays(state.calendarDate, step * 7);
          else {
            const value = new Date(
              state.calendarDate.slice(0, 7) + "-01T12:00:00Z",
            );
            value.setUTCMonth(value.getUTCMonth() + step);
            state.calendarDate = value.toISOString().slice(0, 10);
          }
          return render();
        }
        case "suggest-comment": {
          const prevLabel = element.textContent;
          element.textContent = "Đang tạo...";
          try {
            const res = await requestCommentSuggestion(Number(id));
            if (res?.ok) {
              toast(
                res.usedHint
                  ? "Đã cập nhật nhận xét theo ghi chú riêng — bạn có thể chỉnh sửa trước khi Lưu sổ."
                  : res.source === "gemini"
                    ? "Đã tạo gợi ý bằng Gemini AI — bạn có thể chỉnh sửa trước khi Lưu sổ."
                    : "Đã tạo gợi ý nhận xét — bạn có thể chỉnh sửa trước khi Lưu sổ.",
              );
            }
          } finally {
            element.textContent = prevLabel;
          }
          return;
        }
        case "suggest-all-comments": {
          const students = state.detail?.hocViens || [];
          if (!students.length) return;
          const prevLabel = element.textContent;
          let okCount = 0;
          let geminiCount = 0;
          try {
            for (let idx = 0; idx < students.length; idx++) {
              element.textContent = `Đang gợi ý (${idx + 1}/${students.length})...`;
              const res = await requestCommentSuggestion(Number(students[idx].hocVienId));
              if (res?.ok) {
                okCount++;
                if (res.source === "gemini") geminiCount++;
              }
            }
            if (okCount > 0) {
              toast(
                geminiCount > 0
                  ? `Đã tạo gợi ý Gemini AI cho ${okCount}/${students.length} học viên.`
                  : `Đã tạo gợi ý nhận xét cho ${okCount}/${students.length} học viên.`,
              );
            }
          } finally {
            element.textContent = prevLabel;
          }
          return;
        }
        case "checkin":
        case "checkout":
          if (action === "checkout" && !window.confirm(text.checkoutConfirm))
            return;
          await api(`${ep.sessions}/${id}/${action}`, "post", {});
          await load();
          await render();
          toast(
            action === "checkin"
              ? "Đã ghi nhận Check-in."
              : "Đã ghi nhận Check-out.",
          );
          return;
        case "accept":
        case "reject":
          if (!cfg.hasProposals) return;
          modal(
            action === "accept" ? "Đồng ý nhận đề xuất" : "Từ chối đề xuất",
            `<form id="${p}-proposal-form" data-id="${id}" data-response="${action === "accept" ? "dong_y" : "tu_choi"}">${action === "reject" ? textarea("Lý do từ chối *", "lyDo", "", 255) : `<p>${escape(text.acceptProposalConfirm)}</p>`}${formFoot("Xác nhận")}</form>`,
          );
          if (action === "reject")
            dialog.querySelector("[name=lyDo]").required = true;
          return;
        case "apply-shift": {
          const opening = state.shiftOpenings.find(
            (item) => String(item.id) === String(id),
          );
          if (!opening) return;
          modal(
            `Ứng tuyển vị trí ${text.roleName}`,
            `<form id="${p}-shift-apply-form" data-id="${escape(opening.id)}">
              <p><b>${escape(opening.maDeXuat)} · ${escape(opening.maLop)}</b>${cfg.showClassType ? " " + classTypeTag(opening.loaiLop) : ""} — ${escape(opening.tenLop)}</p>
              <p class="tp-muted">Ca ngày ${date(opening.ngay)} · ${time(opening.gioBatDau)}–${time(opening.gioKetThuc)} · ${escape(opening.tenMon)} · ${escape(opening.tenCapLop)}</p>
              ${opening.yeuCau ? `<p class="tp-muted">Yêu cầu: ${escape(opening.yeuCau)}</p>` : ""}
              ${textarea("Lời nhắn cho Giáo vụ (tùy chọn)", "ghiChu", "", 500)}
              ${formFoot("Gửi đơn ứng tuyển")}
            </form>`,
          );
          return;
        }
        case "apply":
          if (!cfg.hasProposals || !ep.opportunities) return;
          if (!window.confirm(text.applyOppConfirm)) return;
          await api(`${ep.opportunities}/${id}/apply`, "post", {});
          await load();
          await render();
          toast(text.applyOppSuccess);
          return;
        case "logout":
          if (state.dirty) {
            openUnsavedLeaveModal(async () => {
              state.dirty = false;
              await AccountUI.logout();
            }, "Đăng xuất không lưu");
            return;
          }
          state.dirty = false;
          await AccountUI.logout();
          return;
        default:
          return;
      }
    }

    async function requestCommentSuggestion(studentId) {
      const form = document.getElementById(`${p}-log-form`);
      if (!form || !state.sessionId) return { ok: false };
      const studentEl = form.querySelector(`details.tp-student[data-student="${studentId}"]`);
      if (!studentEl) return { ok: false };

      const attEl = studentEl.querySelector(`[name="attendance-${studentId}"]`);
      const scoreEl = studentEl.querySelector(`[name="score-${studentId}"]`);
      const levelEl = studentEl.querySelector(`[name="level-${studentId}"]`);
      const attitudeEl = studentEl.querySelector(`[name="attitude-${studentId}"]`);
      const toneEl = studentEl.querySelector(`[data-ai-tone="${studentId}"]`);
      const hintEl = studentEl.querySelector(`[data-ai-hint="${studentId}"]`);
      const statusEl = studentEl.querySelector(`[data-ai-status="${studentId}"]`);

      const att = attEl?.value || "";
      const absent = isAbsentStatus(att);
      const canGrade = form.dataset.canGrade === "1";

      let score = null;
      if (!absent && canGrade && scoreEl && !scoreEl.disabled && scoreEl.value !== "") {
        score = Number(scoreEl.value);
        if (Number.isNaN(score) || score < 0 || score > 10) {
          toast("Điểm bài tập phải nằm trong khoảng 0 đến 10.");
          return { ok: false };
        }
      }

      const payload = {
        hocVienId: Number(studentId),
        chuDe: form.elements.chuDe?.value?.trim() || null,
        noiDung: form.elements.noiDung?.value?.trim() || null,
        trangThaiDiemDanh: att || null,
        diemBaiTapGiay: score,
        mucTiepThu: !absent && levelEl && !levelEl.disabled && levelEl.value !== "" ? Number(levelEl.value) : null,
        thaiDo: !absent && attitudeEl && !attitudeEl.disabled && attitudeEl.value !== "" ? attitudeEl.value : null,
        tone: toneEl?.value || "chuan",
        coBaiTapTruoc: canGrade,
        ghiChuGiaoVien: hintEl?.value?.trim() || null,
      };

      const data = await api(`${ep.sessions}/${state.sessionId}/suggest-comment`, "post", payload);
      studentEl.open = true;

      const noteEl = studentEl.querySelector(`[name="note-${studentId}"]`);
      const improveEl = studentEl.querySelector(`[name="improve-${studentId}"]`);
      const commentEl = studentEl.querySelector(`[name="comment-${studentId}"]`);
      const touched = [];

      if (noteEl && data.nhanXetBuoiHoc) {
        noteEl.value = data.nhanXetBuoiHoc;
        touched.push(noteEl);
      }
      if (improveEl && data.huongCaiThien) {
        improveEl.value = data.huongCaiThien;
        touched.push(improveEl);
      }
      if (commentEl && !commentEl.disabled && data.nhanXetBaiTap) {
        commentEl.value = data.nhanXetBaiTap;
        touched.push(commentEl);
      }

      touched.forEach((fieldEl) => {
        fieldEl.classList.remove("tp-ai-flash");
        void fieldEl.offsetWidth;
        fieldEl.classList.add("tp-ai-flash");
      });
      state.dirty = true;
      updateLogProgressBar();

      if (statusEl) {
        const delta = data.contextUsed?.chenhLechDiem;
        const deltaText =
          typeof delta === "number" && delta !== 0
            ? ` · ${delta > 0 ? "+" : ""}${delta}đ so với buổi trước`
            : "";
        const hintBadge = data.contextUsed?.coGhiChuGiaoVien
          ? " · Theo ghi chú GV"
          : "";
        const sourceLabel = data.source === "gemini" ? "Gemini AI" : "Gợi ý thông minh";
        statusEl.innerHTML = `<span class="tag ${data.source === "gemini" ? "ok" : "i"}">${escape(sourceLabel + hintBadge + deltaText)}</span>`;
        statusEl.hidden = false;
      }

      return {
        ok: true,
        source: data.source || "smart_template",
        usedHint: Boolean(data.contextUsed?.coGhiChuGiaoVien),
      };
    }

    function updatePickedFileLabel(target) {
      if (!target.matches('input[type="file"]')) return;
      const form = target.closest(`#${p}-material-form`);
      const info = form?.querySelector("[data-selected-file]");
      const drop = form?.querySelector("[data-upload-drop]");
      const titleEl = form?.querySelector("[data-upload-title]");
      const picked = target.files?.[0];
      if (drop) drop.classList.toggle("has-file", Boolean(picked));
      if (titleEl) {
        titleEl.textContent = picked
          ? "Đã chọn tệp — bấm để đổi tệp khác"
          : "Chọn tệp từ máy hoặc kéo thả vào đây";
      }
      if (info) {
        if (picked) {
          info.innerHTML = `<span class="tp-picked-name">📄 ${escape(picked.name)}</span><span class="tp-picked-meta">${escape(formatBytes(picked.size))} · Bấm <b>Lưu tài liệu</b> để tải lên</span>`;
          info.hidden = false;
        } else {
          info.innerHTML = "";
          info.hidden = true;
        }
      }
    }

    document.addEventListener("dragover", (event) => {
      const drop = event.target?.closest?.("[data-upload-drop]");
      if (!drop) return;
      event.preventDefault();
      drop.classList.add("is-dragover");
    });
    document.addEventListener("dragleave", (event) => {
      const drop = event.target?.closest?.("[data-upload-drop]");
      if (!drop) return;
      if (!drop.contains(event.relatedTarget)) drop.classList.remove("is-dragover");
    });
    document.addEventListener("drop", (event) => {
      const drop = event.target?.closest?.("[data-upload-drop]");
      if (!drop) return;
      event.preventDefault();
      drop.classList.remove("is-dragover");
      const fileInput = drop.querySelector('input[type="file"]');
      const file = event.dataTransfer?.files?.[0];
      if (fileInput && file) {
        const dt = new DataTransfer();
        dt.items.add(file);
        fileInput.files = dt.files;
        state.materialDirty = true;
        updatePickedFileLabel(fileInput);
      }
    });

    document.addEventListener("click", async (event) => {
      if (!event.target.closest(".tp-account")) accountMenu(false);
      if (
        !event.target.closest(`#${p}-notif-panel`) &&
        !event.target.closest('[data-action="notifications"]')
      ) {
        notifPanel(false);
      }
      const element = event.target.closest("[data-action]");
      if (!element || element.disabled) return;
      element.disabled = true;
      try {
        await act(element.dataset.action, element.dataset.id, element, event);
      } catch (error) {
        toast(error.message);
      } finally {
        element.disabled = false;
      }
    });
    document.addEventListener(
      "keydown",
      (event) => {
        if (event.key === "Escape") {
          accountMenu(false);
          notifPanel(false);
        }
        if (
          event.key === "Enter" &&
          !event.isComposing &&
          event.target?.matches?.("[data-ai-hint]")
        ) {
          event.preventDefault();
          event.stopPropagation();
          const btn = event.target
            .closest("[data-ai-bar]")
            ?.querySelector('[data-action="suggest-comment"]');
          if (btn && !btn.disabled) btn.click();
        }
      },
      true,
    );

    document.addEventListener("change", async (event) => {
      const { name, value } = event.target;
      const availForm = event.target.closest(`#${p}-availability-form`);
      if (availForm) {
        if (name === "thu" && !availForm.dataset.id && availForm.dataset.touched !== "1") {
          const suggested = suggestFreeSlot(Number(value));
          availForm.elements.start.value = suggested.start;
          availForm.elements.end.value = suggested.end;
          const hint = availForm.querySelector("[data-avail-hint]");
          if (hint) {
            hint.textContent = suggested.start
              ? ""
              : "Ngày này đã phủ kín các khung gợi ý — vui lòng chọn thứ khác hoặc nhập khung giờ còn trống.";
            hint.hidden = Boolean(suggested.start);
          }
          validateAvailability(false);
        } else {
          if (name === "start" || name === "end") availForm.dataset.touched = "1";
          validateAvailability(true);
        }
      }
      const reqForm = event.target.closest(`#${p}-request-form`);
      if (reqForm && name !== "loai") {
        if (
          [
            "ngayMoi",
            "gioBatDau",
            "gioKetThuc",
            "checkinMoiDate",
            "checkinMoiTime",
            "checkoutMoiDate",
            "checkoutMoiTime",
          ].includes(name)
        ) {
          reqForm.dataset.scheduleTouched = "1";
        }
        if (name === "buoiHocId") {
          const next = state.workspace.sessions.find(
            (s) => String(s.id) === String(value),
          );
          const originBox = reqForm.querySelector("[data-origin-schedule]");
          if (originBox) {
            originBox.innerHTML = originScheduleHtml(next);
            originBox.hidden = !next;
          }
          if (next) {
            const hasScheduleFields = Boolean(
              reqForm.elements.ngayMoi || reqForm.elements.checkinMoiDate,
            );
            const shouldSync =
              hasScheduleFields &&
              (reqForm.dataset.scheduleTouched !== "1" ||
                window.confirm(
                  "Bạn đã chỉnh sửa khung giờ đề xuất. Cập nhật lại theo lịch của ca vừa chọn?",
                ));
            if (shouldSync) {
              if (reqForm.elements.ngayMoi)
                reqForm.elements.ngayMoi.value = next.ngay || "";
              if (reqForm.elements.gioBatDau)
                reqForm.elements.gioBatDau.value = time(next.gioBatDau);
              if (reqForm.elements.gioKetThuc)
                reqForm.elements.gioKetThuc.value = time(next.gioKetThuc);
              if (reqForm.elements.checkinMoiDate) {
                const inParts = (
                  next.checkinLuc || `${next.ngay}T${next.gioBatDau}`
                )
                  .replace(" ", "T")
                  .split("T");
                reqForm.elements.checkinMoiDate.value = inParts[0] || "";
                if (reqForm.elements.checkinMoiTime)
                  reqForm.elements.checkinMoiTime.value =
                    inParts[1]?.slice(0, 5) || "";
              }
              if (reqForm.elements.checkoutMoiDate) {
                const outParts = (
                  next.checkoutLuc || `${next.ngay}T${next.gioKetThuc}`
                )
                  .replace(" ", "T")
                  .split("T");
                reqForm.elements.checkoutMoiDate.value = outParts[0] || "";
                if (reqForm.elements.checkoutMoiTime)
                  reqForm.elements.checkoutMoiTime.value =
                    outParts[1]?.slice(0, 5) || "";
              }
              reqForm.dataset.scheduleTouched = "";
            }
          }
        }
        if (name === "lyDo") {
          const k = `${reqForm.elements.loai?.value || ""}:${reqForm.elements.buoiHocId?.value || ""}`;
          requestDrafts.lastReason = value;
          requestDrafts.byKey[k] = value;
        }
        validateRequest();
      }
      if (
        event.target.closest(`#${p}-log-form`) &&
        event.target.matches("[data-time24],input[type=date]")
      )
        validateTimeFields(event.target.form);
      if (event.target.closest(`#${p}-log-form`) && !event.target.matches("[data-ai-tone],[data-ai-hint]")) {
        state.dirty = true;
        const errEl = document.querySelector(`#${p}-log-form [data-form-error]`);
        if (errEl) errEl.hidden = true;
        if (name === "baiTapChamId") {
          const prevList = Array.isArray(state.detail?.danhSachBaiTapTruoc)
            ? state.detail.danhSachBaiTapTruoc
            : [];
          const pickedHw = prevList.find((item) => String(item.id) === String(value));
          const linkBox = document.querySelector(`#${p}-log-form [data-prev-hw-link]`);
          if (linkBox) {
            linkBox.innerHTML = link(pickedHw?.fileDeBaiUrl, "Xem đề bài buổi trước");
          }
        }
        if (name && (name.startsWith("attendance-") || name.startsWith("score-"))) {
          syncStudentAttendanceRow(event.target.closest("details.tp-student"));
        }
        updateLogProgressBar();
      }
      if (cfg.canEditMaterial && event.target.closest(`#${p}-material-form`)) {
        state.materialDirty = true;
        updatePickedFileLabel(event.target);
      }
      if (reqForm && name === "loai") {
        const currentLyDo = reqForm.elements.lyDo?.value ?? "";
        const currentSid = reqForm.elements.buoiHocId?.value ?? "";
        requestDrafts.lastReason = currentLyDo;
        if (cfg.hasProposals && value === "xin_lop") {
          dialog.close();
          await navigate("recruit");
        } else {
          requestModal(value, currentSid, currentLyDo);
        }
        return;
      }
      const fields = {
        "calendar-date": "calendarDate",
        "class-filter": "classFilter",
        "request-filter": "requestFilter",
        "timesheet-month": "month",
      };
      if (name === "availability-month" && value) {
        state.availabilityDate = value + "-01";
        refreshAvailability();
        return;
      }
      if (name === "calendar-month" && value) {
        state.calendarDate = value + "-01";
        await render();
        return;
      }
      if (fields[name] && value !== undefined) {
        if (
          (name === "calendar-date" && !value) ||
          (name === "timesheet-month" && !value)
        )
          return;
        state[fields[name]] = value;
        await render();
      }
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") accountMenu(false);
    });

    document.addEventListener(
      "invalid",
      (event) => {
        const student = event.target.closest("details.tp-student");
        if (student) student.open = true;
      },
      true,
    );

    document.addEventListener("input", (event) => {
      const { name, value } = event.target;
      const availForm = event.target.closest(`#${p}-availability-form`);
      if (availForm) {
        if (name === "start" || name === "end") availForm.dataset.touched = "1";
        validateAvailability(true);
      }
      const reqForm = event.target.closest(`#${p}-request-form`);
      if (reqForm && name !== "loai") {
        if (
          [
            "ngayMoi",
            "gioBatDau",
            "gioKetThuc",
            "checkinMoiDate",
            "checkinMoiTime",
            "checkoutMoiDate",
            "checkoutMoiTime",
          ].includes(name)
        ) {
          reqForm.dataset.scheduleTouched = "1";
        }
        if (name === "lyDo") {
          const k = `${reqForm.elements.loai?.value || ""}:${reqForm.elements.buoiHocId?.value || ""}`;
          requestDrafts.lastReason = value;
          requestDrafts.byKey[k] = value;
        }
        validateRequest();
      }
      if (
        event.target.closest(`#${p}-log-form`) &&
        event.target.matches("[data-time24],input[type=date]")
      )
        validateTimeFields(event.target.form);
      if (event.target.closest(`#${p}-log-form`) && !event.target.matches("[data-ai-tone],[data-ai-hint]")) {
        state.dirty = true;
        const errEl = document.querySelector(`#${p}-log-form [data-form-error]`);
        if (errEl) errEl.hidden = true;
        if (name === "baiTapChamId") {
          const prevList = Array.isArray(state.detail?.danhSachBaiTapTruoc)
            ? state.detail.danhSachBaiTapTruoc
            : [];
          const pickedHw = prevList.find((item) => String(item.id) === String(value));
          const linkBox = document.querySelector(`#${p}-log-form [data-prev-hw-link]`);
          if (linkBox) {
            linkBox.innerHTML = link(pickedHw?.fileDeBaiUrl, "Xem đề bài buổi trước");
          }
        }
        if (name && (name.startsWith("attendance-") || name.startsWith("score-"))) {
          syncStudentAttendanceRow(event.target.closest("details.tp-student"));
        }
        updateLogProgressBar();
      }
      if (cfg.canEditMaterial && event.target.closest(`#${p}-material-form`)) {
        state.materialDirty = true;
        updatePickedFileLabel(event.target);
      }
    });

    document.addEventListener("submit", async (event) => {
      const form = event.target;
      if (!form.id.startsWith(`${p}-`)) return;
      event.preventDefault();
      if (!validateTimeFields(form)) return;
      if (form.id === `${p}-request-form` && !validateRequest()) return;
      if (form.id === `${p}-availability-form` && !validateAvailability())
        return;
      const errorElement = form.querySelector("[data-form-error]");
      errorElement.hidden = true;
      if (form.id === `${p}-log-form`) {
        if (document.activeElement?.matches?.("[data-ai-hint]")) return;
        const info = inspectLogProgress();
        const requiredIssues = [];
        if (info.missingTopic) requiredIssues.push("Chưa nhập Chủ đề bài học");
        if (info.missingAttendance.length)
          requiredIssues.push(
            `Chưa điểm danh cho ${formatNameList(info.missingAttendance)}`,
          );
        if (info.invalidScores.length)
          requiredIssues.push(
            `Điểm bài tập (0–10) chưa hợp lệ cho ${formatNameList(info.invalidScores)}`,
          );
        if (requiredIssues.length) {
          errorElement.textContent = `Chưa thể lưu sổ: ${requiredIssues.join("; ")}.`;
          errorElement.hidden = false;
          toast("Vui lòng hoàn thiện các mục bắt buộc trên Sổ buổi học.");
          focusLogField(info.firstRequiredEl);
          updateLogProgressBar();
          return;
        }
        const allowEmpty = form.dataset.allowEmptyComments === "1";
        form.dataset.allowEmptyComments = "";
        if (!allowEmpty && info.missingComments.length) {
          const submitMode = event.submitter?.value || "save";
          openLogGuardModal({
            title: "Còn học viên chưa có nhận xét",
            intro:
              "Bạn đã điểm danh đầy đủ nhưng vẫn còn học viên chưa có nhận xét buổi học. Bạn muốn ở lại bổ sung hay vẫn lưu sổ ngay?",
            items: [
              `Chưa có nhận xét buổi học cho ${info.missingComments.length}/${info.totalStudents} học viên (${formatNameList(info.missingComments)}).`,
            ],
            stayLabel: "Ở lại viết nhận xét",
            leaveLabel:
              submitMode === "checkout" ? "Vẫn lưu & Check-out" : "Vẫn lưu sổ",
            danger: false,
            onStay: () => focusLogField(info.firstCommentEl),
            onProceed: () => {
              form.dataset.allowEmptyComments = "1";
              const targetBtn =
                form.querySelector(`button[type="submit"][value="${submitMode}"]`) ||
                form.querySelector('button[type="submit"]');
              if (form.requestSubmit && targetBtn) form.requestSubmit(targetBtn);
              else form.dispatchEvent(new Event("submit", { cancelable: true, bubbles: true }));
            },
          });
          return;
        }
      }
      form.setAttribute("aria-busy", "true");
      const submitters = [...form.querySelectorAll("[type=submit]")];
      submitters.forEach((item) => {
        item.disabled = true;
      });
      const values = new FormData(form);
      try {
        if (form.id === `${p}-request-form`) {
          const body = Object.fromEntries(
            [...values].filter(
              ([key]) => !/^(checkinMoi|checkoutMoi)(Date|Time)$/.test(key),
            ),
          );
          if (body.loai === "dieu_chinh_cong") {
            body.checkinMoi = dateTimeValue(values, "checkinMoi");
            body.checkoutMoi = dateTimeValue(values, "checkoutMoi");
          }
          body.buoiHocId = Number(body.buoiHocId);
          await api(ep.requests, "post", body);
          requestDrafts.lastReason = "";
          delete requestDrafts.byKey[`${body.loai}:${body.buoiHocId}`];
        } else if (form.id === `${p}-availability-form`) {
          await api(
            ep.availability + (form.dataset.id ? "/" + form.dataset.id : ""),
            form.dataset.id ? "put" : "post",
            {
              thu: Number(values.get("thu")),
              gioBatDau: values.get("start"),
              gioKetThuc: values.get("end"),
            },
          );
        } else if (form.id === `${p}-availability-delete-form`) {
          await api(`${ep.availability}/${form.dataset.id}`, "delete");
        } else if (form.id === `${p}-shift-apply-form`) {
          await api(
            `/academic/scheduling/openings/${form.dataset.id}/apply`,
            "post",
            { ghiChu: values.get("ghiChu")?.trim() || null },
          );
        } else if (cfg.hasProposals && form.id === `${p}-proposal-form`) {
          await api(
            `/academic/admissions/proposals/${form.dataset.id}/respond`,
            "post",
            {
              trangThai: form.dataset.response,
              lyDo: values.get("lyDo") || null,
            },
          );
        } else if (cfg.canEditMaterial && form.id === `${p}-material-form`) {
          const sid = form.dataset.sessionId || state.sessionId;
          const fileInput = form.querySelector('input[name="file"]');
          const file = fileInput?.files?.[0] || null;
          if (file && file.size > 10 * 1024 * 1024) {
            throw new Error("Tệp tài liệu vượt quá dung lượng tối đa 10 MB.");
          }
          const payload = new FormData();
          if (file) payload.append("file", file);
          const fileUrl = String(values.get("fileUrl") || "").trim();
          const tieuDe = String(values.get("tieuDe") || "").trim();
          const ghiChu = String(values.get("ghiChu") || "").trim();
          if (fileUrl) payload.append("fileUrl", fileUrl);
          if (tieuDe) payload.append("tieuDe", tieuDe);
          if (ghiChu) payload.append("ghiChu", ghiChu);
          state.detail = await api(`${ep.sessions}/${sid}/material`, "post", payload);
          state.materialDirty = false;
        } else if (form.id === `${p}-log-form`) {
          const num = (name) =>
            values.get(name) === "" || values.get(name) === null
              ? null
              : Number(values.get(name));
          const hwIdRaw = values.get("baiTapChamId");
          const body = {
            revision: state.detail.revision,
            chuDe: values.get("chuDe"),
            noiDung: values.get("noiDung"),
            baiTapChamId: hwIdRaw ? Number(hwIdRaw) : null,
            hocViens: state.detail.hocViens.map((student) => {
              const att = values.get("attendance-" + student.hocVienId);
              const absent = isAbsentStatus(att);
              return {
                hocVienId: Number(student.hocVienId),
                trangThaiDiemDanh: att,
                diemBaiTapGiay: absent ? null : num("score-" + student.hocVienId),
                nhanXetBaiTap: absent
                  ? null
                  : values.get("comment-" + student.hocVienId) || null,
                mucTiepThu: absent ? null : num("level-" + student.hocVienId),
                thaiDo: absent
                  ? null
                  : values.get("attitude-" + student.hocVienId) || null,
                nhanXetBuoiHoc: values.get("note-" + student.hocVienId),
                huongCaiThien: values.get("improve-" + student.hocVienId),
              };
            }),
          };
          state.detail = await api(
            `${ep.sessions}/${state.sessionId}/log`,
            "put",
            body,
          );
          state.dirty = false;
          if (event.submitter?.value === "checkout") {
            try {
              await api(
                `${ep.sessions}/${state.sessionId}/checkout`,
                "post",
                {},
              );
            } catch (error) {
              await load();
              await render();
              toast("Sổ đã lưu. Check-out chưa thành công. " + error.message);
              return;
            }
          }
        }
        await load();
        dialog.close();
        await render();
        if (form.id.startsWith(`${p}-availability-`) && availabilityInProfile)
          viewProfile();
        toast(
          form.id === `${p}-availability-delete-form`
            ? "Đã xóa lịch rảnh."
            : form.id === `${p}-shift-apply-form`
              ? "Đã gửi đơn ứng tuyển. Chờ Giáo vụ phê duyệt."
              : form.id === `${p}-material-form`
                ? "Đã tải lên và lưu tài liệu buổi học."
                : "Đã lưu thành công.",
        );
      } catch (error) {
        errorElement.textContent = error.message;
        errorElement.hidden = false;
        errorElement.scrollIntoView({ block: "nearest" });
      } finally {
        form.removeAttribute("aria-busy");
        submitters.forEach((item) => {
          item.disabled = false;
        });
        if (form.id === `${p}-availability-form` && form.isConnected)
          validateAvailability();
        if (form.id === `${p}-request-form` && form.isConnected)
          validateRequest();
      }
    });

    document
      .getElementById(`${p}-menu`)
      .addEventListener("click", () =>
        menu(!document.body.classList.contains("menu-open")),
      );
    document
      .getElementById(`${p}-backdrop`)
      .addEventListener("click", () => menu(false));

    window.addEventListener("focus", async () => {
      const matForm = document.getElementById(`${p}-material-form`);
      const hasPickedFile = Boolean(
        matForm?.querySelector('input[type="file"]')?.files?.length,
      );
      if (
        !state.workspace ||
        state.dirty ||
        state.materialDirty ||
        hasPickedFile ||
        dialog.open ||
        state.tab === "session"
      )
        return;
      try {
        await load();
        await render();
      } catch (error) {
        toast(error.message);
      }
    });

    window.addEventListener("beforeunload", (event) => {
      if (state.dirty) {
        event.preventDefault();
        event.returnValue = "";
      }
    });

    window.addEventListener("hashchange", () =>
      navigate(location.hash.split(cfg.hashPrefix)[1] || "dash"),
    );

    document.getElementById(`${p}-nav`).innerHTML = Object.entries(screens)
      .map(([key, label], index) =>
        key === "log" || key === "session"
          ? ""
          : `<button type="button" data-action="tab" data-id="${key}"><span class="nav-icon"><svg class="svg-ico" viewBox="0 0 24 24">${ICONS[index]}</svg></span>${label}</button>`,
      )
      .join("");

    window.addEventListener("account-profile-updated", () => {
      profileUpdate = load()
        .then(() => {
          if (!state.dirty) return render();
        })
        .catch((error) => toast(error.message));
    });

    AccountUI.setProfileView(async () => {
      await profileUpdate;
      return availabilitySummary();
    });

    load()
      .then(() =>
        navigate(location.hash.split(cfg.hashPrefix)[1] || "dash", null, false),
      )
      .catch((error) => {
        content.innerHTML =
          head(cfg.portalTitle) +
          `<div class="tp-error" role="alert">${escape(error.message)} ${button("Thử lại", "reload")}</div>`;
      });
  }

  return { mount };
})();
