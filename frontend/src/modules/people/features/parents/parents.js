"use strict";

// Parent workspace. The staff management screen remains below in its own scope.
(() => {
  if (!document.getElementById("parent-workspace")) return;
  document.addEventListener("DOMContentLoaded", () => {
    if (!AccessService.requireAuth(["PHU_HUYNH"])) return;
    const $ = (id) => document.getElementById(id);
    const esc = (value) =>
      String(value ?? "").replace(
        /[&<>"']/g,
        (char) =>
          ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;",
          })[char],
      );
    const money = (value) =>
      new Intl.NumberFormat("vi-VN", {
        style: "currency",
        currency: "VND",
        maximumFractionDigits: 0,
      }).format(Number(value || 0));
    const tag = (label, tone = "i") =>
      `<span class="tag ${tone}">${esc(label)}</span>`;
    const empty = (text) => `<div class="parent-empty">${esc(text)}</div>`;
    const emptyRow = (columns, text) =>
      `<tr><td colspan="${columns}">${empty(text)}</td></tr>`;
    const button = (label, action, id = "", style = "") =>
      `<button class="btn sm ${style}" type="button" data-action="${action}" data-id="${esc(id)}" ${label === "✕" ? 'aria-label="Đóng hộp thoại"' : ""}>${esc(label)}</button>`;
    const item = (label, value) =>
      `<div class="item"><span>${esc(label)}</span><span>${value}</span></div>`;
    const account = AccessService.getCurrentUser();
    const dialog = $("parent-dialog");
    let data = {
      students: [],
      courses: [],
      schedules: {},
      leaveEligibleSessions: {},
      scheduleRange: null,
      learningNotes: {},
      invoices: {},
      leaveRequests: [],
      transactions: [],
    };
    let notifications = [];
    let proposals = [];
    let childId =
      localStorage.getItem(AppConfig.STORAGE_KEYS.CURRENT_STUDENT_ID) || "";
    let loaded = false;
    let loading = false;
    let calendarView = "week";
    let serverNow = new Date();
    let calendarDay = dayKey(serverNow);
    let activeScreen = "dash";
    let toastTimer;
    let loadedRange = null;
    let rangeVersion = 0;
    let billingAutoTimer = null;

    function dayKey(date) {
      return new Intl.DateTimeFormat("sv-SE", {
        timeZone: "Asia/Ho_Chi_Minh",
      }).format(date);
    }
    function dateKey(value) {
      if (!value) return "";
      if (/^\d{4}-\d{2}-\d{2}/.test(value)) return value.slice(0, 10);
      const match = String(value).match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
      return match ? `${match[3]}-${match[2]}-${match[1]}` : "";
    }
    function shiftDay(value, days) {
      const date = new Date(`${value}T12:00:00Z`);
      date.setUTCDate(date.getUTCDate() + days);
      return date.toISOString().slice(0, 10);
    }
    function displayDate(value) {
      const key = dateKey(value);
      return key ? key.split("-").reverse().join("/") : value || "—";
    }
    function displayTime(value) {
      if (!value) return "—";
      const date = new Date(String(value).replace(" ", "T") + "+07:00");
      return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat("vi-VN", {
            day: "2-digit",
            month: "2-digit",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
            timeZone: "Asia/Ho_Chi_Minh",
          }).format(date);
    }
    function sessionStart(session) {
      const date = dateKey(session.ngay || session.date);
      const time =
        session.gioBatDau || String(session.time || "").split(" - ")[0];
      return date && time
        ? new Date(`${date}T${time.slice(0, 5)}:00+07:00`).getTime()
        : 0;
    }
    function student() {
      return data.students.find((row) => String(row.id) === childId);
    }
    function sessions() {
      return [...(data.schedules[childId] || [])].sort(
        (left, right) => sessionStart(left) - sessionStart(right),
      );
    }
    function notes() {
      return data.learningNotes[childId] || [];
    }
    function invoices() {
      return data.invoices[childId] || [];
    }
    function pendingPayment(invoice) {
      return data.transactions.find(
        (row) =>
          row.invCode === invoice.code &&
          ["khoi_tao", "cho_xac_nhan"].includes(row.status),
      );
    }
    function notify(message, error = false) {
      clearTimeout(toastTimer);
      $("parent-toast").textContent = message;
      $("parent-toast").classList.toggle("error", error);
      $("parent-toast").hidden = false;
      toastTimer = setTimeout(() => {
        $("parent-toast").hidden = true;
      }, 5000);
    }
    async function busy(control, work) {
      if (control.disabled) return;
      control.disabled = true;
      try {
        await work();
      } catch (error) {
        notify(error.message || "Không thể xử lý yêu cầu.", true);
      } finally {
        if (control.isConnected) {
          control.disabled =
            control.dataset.action === "read-all" &&
            !notifications.some((row) => !row.daDoc);
        }
      }
    }
    function documentLink(url, fileName = "") {
      if (!url) return '<span class="parent-muted">—</span>';
      try {
        const isLocal = url.startsWith("/") && !url.startsWith("//") && !url.includes("\\");
        const parsed = new URL(url, isLocal ? window.location.origin : undefined);
        if (!["http:", "https:"].includes(parsed.protocol))
          return '<span class="parent-muted">—</span>';
        const label = fileName ? `Tải: ${fileName}` : "Xem tệp";
        return `<a class="btn sm" href="${esc(parsed.href)}" target="_blank" rel="noopener noreferrer">${esc(label)}</a>`;
      } catch {
        return '<span class="parent-muted">Tệp chưa khả dụng</span>';
      }
    }

    $("currentUserName").textContent = account.hoTen || account.username;
    $("accountMenuName").textContent = account.hoTen || account.username;
    $("parentAvatar").textContent = AccountUI.initial(account.hoTen || account.username);

    function visibleCalendarRange() {
      if (calendarView === "month") {
        const first = `${calendarDay.slice(0, 7)}-01`;
        const date = new Date(`${first}T12:00:00Z`);
        const leadingDays = (date.getUTCDay() + 6) % 7;
        const start = shiftDay(first, -leadingDays);
        const daysInMonth = new Date(
          Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0),
        ).getUTCDate();
        const cells = Math.ceil((leadingDays + daysInMonth) / 7) * 7;
        return { from: start, to: shiftDay(start, cells - 1) };
      }
      const date = new Date(`${calendarDay}T12:00:00Z`);
      const monday = shiftDay(calendarDay, -((date.getUTCDay() + 6) % 7));
      return { from: monday, to: shiftDay(monday, 6) };
    }
    async function ensureCalendarRangeLoaded() {
      if (!loaded || !loadedRange || !loadedRange.tuNgay || !loadedRange.denNgay) return;
      const visible = visibleCalendarRange();
      if (visible.from >= loadedRange.tuNgay && visible.to <= loadedRange.denNgay) return;
      const version = ++rangeVersion;
      const fetchFrom = shiftDay(visible.from, -30);
      const fetchTo = shiftDay(visible.to, 90);
      try {
        const res = await HttpService.get(
          `/people/parents/portal?tuNgay=${encodeURIComponent(fetchFrom)}&denNgay=${encodeURIComponent(fetchTo)}`,
        );
        if (version !== rangeVersion || !res?.data) return;
        data.schedules = res.data.schedules || data.schedules;
        if (res.data.leaveEligibleSessions)
          data.leaveEligibleSessions = res.data.leaveEligibleSessions;
        data.scheduleRange = res.data.scheduleRange || {
          tuNgay: fetchFrom,
          denNgay: fetchTo,
        };
        loadedRange = data.scheduleRange;
        renderCalendar();
      } catch (error) {
        if (version === rangeVersion) {
          notify(
            error.message || "Không tải được lịch học trong khoảng thời gian đã chọn.",
            true,
          );
        }
      }
    }
    async function loadData(rangeOverride = null) {
      if (loading) return;
      loading = true;
      $("parent-refresh").disabled = true;
      const activeRange = rangeOverride || loadedRange;
      const portalUrl =
        activeRange?.tuNgay && activeRange?.denNgay
          ? `/people/parents/portal?tuNgay=${encodeURIComponent(activeRange.tuNgay)}&denNgay=${encodeURIComponent(activeRange.denNgay)}`
          : "/people/parents/portal";
      const results = await Promise.allSettled([
        HttpService.get(portalUrl),
        HttpService.get("/communication/notifications"),
        HttpService.get("/academic/admissions/proposals"),
      ]);
      const failures = [];
      if (results[0].status === "fulfilled") {
        data = results[0].value.data;
        loaded = true;
        loadedRange = data.scheduleRange || activeRange || null;
        serverNow = data.serverTime ? new Date(data.serverTime) : new Date();
        if (!data.students.some((row) => String(row.id) === childId))
          childId = String(data.students[0]?.id || "");
        localStorage.setItem(
          AppConfig.STORAGE_KEYS.CURRENT_STUDENT_ID,
          childId,
        );
      } else {
        loaded = false;
        failures.push(
          results[0].reason.message || "Không tải được dữ liệu học sinh.",
        );
      }
      notifications =
        results[1].status === "fulfilled" ? results[1].value.data : [];
      proposals =
        results[2].status === "fulfilled" ? results[2].value.data.items : [];
      if (results[1].status === "rejected")
        failures.push("Không tải được thông báo.");
      if (results[2].status === "rejected")
        failures.push("Không tải được đề xuất người dạy.");
      $("parentLoadError").hidden = failures.length === 0;
      $("parentErrorText").textContent = failures.join(" ");
      $("parentDate").textContent = new Intl.DateTimeFormat("vi-VN", {
        weekday: "long",
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        timeZone: "Asia/Ho_Chi_Minh",
      }).format(serverNow);
      render();
      loading = false;
      $("parent-refresh").disabled = false;
      scheduleBillingAutoSync();
    }

    function renderChildren() {
      const count = data.students.length;
      const selector = $("studentSelector");
      const selectorLabel = selector?.closest("label");
      const chipsBox = $("kidChipsContainer");
      selector.innerHTML = count
        ? data.students
            .map(
              (row) =>
                `<option value="${esc(row.id)}" ${String(row.id) === childId ? "selected" : ""}>${esc(row.hoTen)} · ${esc(row.tenCapLop || row.truong || "Học viên")}</option>`,
            )
            .join("")
        : '<option value="">Chưa liên kết học sinh</option>';
      selector.disabled = !loaded || !count;
      $("parentNoChildren").hidden = !loaded || count > 0;
      const useDropdown = count >= 5;
      if (selectorLabel) selectorLabel.hidden = !useDropdown;
      if (chipsBox) {
        chipsBox.hidden = useDropdown;
        chipsBox.innerHTML = data.students
          .map(
            (row) =>
              `<button class="chip ${String(row.id) === childId ? "on" : ""}" type="button" data-action="child" data-id="${esc(row.id)}" aria-pressed="${String(row.id) === childId}">${esc(row.hoTen)}${row.tenCapLop ? `<small>${esc(row.tenCapLop)}</small>` : ""}</button>`,
          )
          .join("");
      }
      document.querySelectorAll("[data-student-name]").forEach((element) => {
        element.textContent = student()?.hoTen || "con";
      });
      document.querySelectorAll("[data-needs-child]").forEach((element) => {
        element.disabled = !loaded || !student();
      });
    }
    function renderProposals() {
      const rows = proposals
        .filter((row) => !row.hocVienId || String(row.hocVienId) === childId)
        .filter((row) => row.ttPhuHuynh === "cho");
      $("parentProposalBanner").innerHTML = rows
        .map(
          (row) =>
            `<div class="card parent-proposal"><div class="row-b"><div><h2>Đề xuất người dạy chờ xác nhận</h2><p><strong>${esc(row.tenNguoiDay)}</strong> · ${esc(row.tenHocVien || row.hoTenLienHe || "")}</p>${row.ghiChu ? `<p>${esc(row.ghiChu)}</p>` : ""}</div><div class="row">${button("Đồng ý", "proposal-accept", row.id, "p")}${button("Từ chối", "proposal-reject", row.id, "danger")}</div></div></div>`,
        )
        .join("");
    }
    function renderDashboard() {
      const past = sessions()
        .filter(
          (row) =>
            sessionStart(row) <= serverNow.getTime() &&
            !["huy", "doi"].includes(row.trangThai),
        )
        .reverse();
      const lesson = past[0];
      const note = notes().find((row) => row.buoiHocId === lesson?.buoiHocId);
      $("parentLessonSummary").innerHTML = lesson
        ? item("Buổi học", esc(`${lesson.course} · ${lesson.date}`)) +
          (lesson.chuDe ? item("Chủ đề", esc(lesson.chuDe)) : "") +
          (lesson.noiDung ? item("Nội dung", `<span class="parent-body-copy clamp-3">${esc(lesson.noiDung)}</span>`) : "") +
          item(
            "Chuyên cần",
            note ? tag(note.attend, note.attend?.startsWith("Vắng") ? "w" : "ok") : '<span class="parent-muted">—</span>',
          ) +
          `<div class="parent-card-actions">${button("Chi tiết", "session", lesson.buoiHocId)}</div>`
        : empty("Chưa có buổi học đã diễn ra.");
      const homework =
        notes().find((row) => row.baiTap || row.fileUrl) || lesson;
      $("parentHomeworkSummary").innerHTML =
        homework && (homework.baiTap || homework.fileUrl)
          ? item("Bài tập", esc(homework.baiTap || "Phiếu bài tập")) +
            (homework.hanNop ? item("Hạn nộp", esc(homework.hanNop)) : "") +
            (homework.fileUrl ? `<div class="parent-card-actions">${documentLink(homework.fileUrl)}</div>` : "")
          : empty("Chưa có bài tập được giao.");
      const upcoming = sessions()
        .filter(
          (row) =>
            sessionStart(row) >= serverNow.getTime() &&
            !["huy", "doi"].includes(row.trangThai),
        )
        .slice(0, 2);
      $("parentUpcoming").innerHTML =
        upcoming
          .map(
            (row) =>
              `<div class="parent-next-session"><div><strong>${esc(row.course)}</strong><p>${esc(row.date)} · ${esc(row.time)}</p><p>${esc([row.teacher, row.room].filter(Boolean).join(" · "))}</p></div>${button("Chi tiết", "session", row.buoiHocId)}</div>`,
          )
          .join("") || empty("Chưa có lịch học sắp tới.");
      const total = invoices().reduce((sum, row) => sum + Number(row.must), 0);
      const paid = invoices().reduce((sum, row) => sum + Number(row.paid), 0);
      $("parentFeeSummary").innerHTML =
        item("Tổng học phí", `<strong>${money(total)}</strong>`) +
        item("Đã đóng", money(paid)) +
        item(
          "Còn lại",
          `<strong class="parent-due">${money(Math.max(0, total - paid))}</strong>`,
        );
    }
    function sessionState(row) {
      if (row.loai === "bu") return "makeup";
      if (row.trangThai === "da_day") return "completed";
      if (["huy", "doi"].includes(row.trangThai)) return "cancelled";
      return "";
    }
    function renderCalendar() {
      const periodLabel = calendarView === "month" ? "Tháng" : "Tuần";
      document
        .querySelector('[data-action="previous-week"]')
        .setAttribute("aria-label", `${periodLabel} trước`);
      document
        .querySelector('[data-action="next-week"]')
        .setAttribute("aria-label", `${periodLabel} sau`);
      const date = new Date(`${calendarDay}T12:00:00Z`);
      const monday = shiftDay(calendarDay, -((date.getUTCDay() + 6) % 7));
      const sunday = shiftDay(monday, 6);
      $("parentCalendarRange").textContent =
        `Tuần: ${displayDate(monday).slice(0, 5)} – ${displayDate(sunday)}`;
      document.querySelectorAll("[data-calendar-view]").forEach((element) => {
        element.classList.toggle(
          "on",
          element.dataset.calendarView === calendarView,
        );
        element.setAttribute(
          "aria-pressed",
          String(element.dataset.calendarView === calendarView),
        );
      });
      if (calendarView === "month") {
        renderMonth();
        return;
      }
      const rows = sessions().filter(
        (row) =>
          dateKey(row.ngay || row.date) >= monday &&
          dateKey(row.ngay || row.date) <= sunday,
      );
      if (calendarView === "list") {
        $("parentCalendar").innerHTML =
          `<div class="parent-calendar-list"><div class="tw"><table><thead><tr><th>Ngày · Giờ</th><th>Khóa học</th><th>Người dạy · Địa điểm</th><th>Loại</th><th class="act-col">Thao tác</th></tr></thead><tbody>${rows.map((row) => `<tr><td><strong>${esc(row.date)}</strong><span class="parent-cell-sub">${esc(row.time)}</span></td><td><strong>${esc(row.course)}</strong></td><td>${esc(row.teacher)}<span class="parent-cell-sub">${esc(row.room)}</span></td><td>${row.loai === "bu" ? tag("Học bù", "purple") : '<span class="parent-muted">Thường</span>'}</td><td class="act-col">${button("Chi tiết", "session", row.buoiHocId)}</td></tr>`).join("") || emptyRow(5, "Không có lịch học trong tuần này.")}</tbody></table></div></div>`;
        return;
      }
      $("parentCalendar").innerHTML = `<div class="cal-week-grid">${Array.from(
        { length: 7 },
        (_, index) => {
          const key = shiftDay(monday, index);
          const today = key === dayKey(serverNow);
          const days = ["T2", "T3", "T4", "T5", "T6", "T7", "CN"];
          const events = rows.filter(
            (row) => dateKey(row.ngay || row.date) === key,
          );
          return `<div class="cal-day-col ${today ? "is-today" : ""}"><div class="cal-col-head ${today ? "is-today" : ""}"><span class="d-name">${days[index]}${today ? '<span class="d-today-badge">Hôm nay</span>' : ""}</span><span class="d-num">${displayDate(key).slice(0, 5)}</span></div><div class="cal-col-body">${events.map((row) => {
            const st = sessionState(row);
            const cardBadge = row.loai === "bu"
              ? tag("Học bù", "purple")
              : st === "completed"
                ? tag("Hoàn tất", "ok")
                : st === "cancelled"
                  ? tag(row.trangThai === "doi" ? "Đổi lịch" : "Đã hủy", "r")
                  : "";
            const metaLine = [row.teacher, row.room].filter(Boolean).join(" · ");
            return `<button type="button" class="ses-card ${st}" data-action="session" data-id="${esc(row.buoiHocId)}"><div class="row-b" style="gap:4px;margin-bottom:3px"><span class="sc-time">${esc(row.time)}</span>${cardBadge}</div><div class="sc-subj clamp-2" style="font-weight:650;color:var(--g900)">${esc(row.course)}</div><div class="sc-loc clamp-1" title="${esc(metaLine)}">${esc(metaLine)}</div></button>`;
          }).join("") || '<div class="cal-col-empty">—</div>'}</div></div>`;
        },
      ).join("")}</div>`;
    }
    function changeCalendarPeriod(direction) {
      if (calendarView === "month") {
        const date = new Date(`${calendarDay.slice(0, 7)}-01T12:00:00Z`);
        date.setUTCMonth(date.getUTCMonth() + direction);
        calendarDay = date.toISOString().slice(0, 10);
      } else {
        calendarDay = shiftDay(calendarDay, direction * 7);
      }
      renderCalendar();
      ensureCalendarRangeLoaded();
    }
    function renderMonth() {
      const first = `${calendarDay.slice(0, 7)}-01`;
      const date = new Date(`${first}T12:00:00Z`);
      const leadingDays = (date.getUTCDay() + 6) % 7;
      const start = shiftDay(first, -leadingDays);
      const daysInMonth = new Date(
        Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0),
      ).getUTCDate();
      const cells = Math.ceil((leadingDays + daysInMonth) / 7) * 7;
      $("parentCalendarRange").textContent =
        `Tháng ${first.slice(5, 7)} / ${first.slice(0, 4)}`;
      const headers = ["T2", "T3", "T4", "T5", "T6", "T7", "CN"];
      const rows = sessions();
      const grid = Array.from({ length: cells }, (_, index) => {
        const key = shiftDay(start, index);
        const events = rows.filter(
          (row) => dateKey(row.ngay || row.date) === key,
        );
        const otherMonth = key.slice(0, 7) !== first.slice(0, 7);
        const today = key === dayKey(serverNow);
        return `<div class="cal-month-cell ${otherMonth ? "other-month" : ""} ${today ? "is-today" : ""}">
          <strong>${Number(key.slice(8))}</strong>
          ${events.map((row) => `<button class="cal-m-chip ${sessionState(row)}" type="button" data-action="session" data-id="${esc(row.buoiHocId)}" title="${esc(row.course)} · ${esc(row.time)}">${esc(row.time.slice(0, 5))} · ${esc(row.course)}</button>`).join("")}
        </div>`;
      }).join("");
      $("parentCalendar").innerHTML =
        `<div class="parent-month-scroll"><div class="cal-month-head">${headers.map((label) => `<span class="cal-month-head-cell">${label}</span>`).join("")}</div><div class="cal-month-grid">${grid}</div></div>`;
    }
    function renderProgressChart(list) {
      const container = $("parentProgressCard");
      if (!container) return;
      const currentStudent = student();
      if (!currentStudent || !list.length) {
        container.innerHTML = `<div class="pp-head"><div><h2>Biểu đồ tiến trình học tập</h2><p class="pp-sub">Tổng hợp điểm bài tập, mức độ tiếp thu và tỷ lệ chuyên cần theo từng buổi.</p></div></div><div class="parent-empty">Chưa có đủ dữ liệu buổi học để vẽ biểu đồ tiến trình. Khi giáo viên chấm điểm hoặc điểm danh, biểu đồ sẽ tự động hiển thị tại đây.</div>`;
        return;
      }
      let present = 0, late = 0, excused = 0, unexcused = 0;
      const chronological = [...list].sort((a, b) => {
        const da = a.ngay || dateKey(a.date) || "";
        const db = b.ngay || dateKey(b.date) || "";
        return da.localeCompare(db) || (Number(a.buoiHocId || 0) - Number(b.buoiHocId || 0));
      });
      const graded = [];
      const compValues = [];
      chronological.forEach((row) => {
        if (row.attend === "Có mặt") present++;
        else if (row.attend === "Đi muộn") late++;
        else if (row.attend === "Vắng có phép") excused++;
        else if (row.attend === "Vắng không phép") unexcused++;
        const numericScore =
          typeof row.diemSo === "number" && Number.isFinite(row.diemSo)
            ? row.diemSo
            : row.score && row.score !== "—" && Number.isFinite(Number(row.score))
              ? Number(row.score)
              : null;
        const compNum =
          typeof row.mucTiepThuSo === "number" && row.mucTiepThuSo >= 1 && row.mucTiepThuSo <= 5
            ? row.mucTiepThuSo
            : null;
        if (compNum !== null) compValues.push(compNum);
        if (numericScore !== null) {
          graded.push({
            date: row.date || displayDate(row.ngay),
            shortDate: (row.date || displayDate(row.ngay)).slice(0, 5),
            course: row.course || "Buổi học",
            score: numericScore,
            comp: compNum,
          });
        }
      });
      const total = list.length;
      const attendedCount = present + late;
      const attendanceRate = Math.round((attendedCount / total) * 100);
      const avgScore = graded.length
        ? graded.reduce((sum, r) => sum + r.score, 0) / graded.length
        : null;
      const latest = graded.length ? graded[graded.length - 1] : null;
      const prev = graded.length >= 2 ? graded[graded.length - 2] : null;
      const delta = latest && prev ? +(latest.score - prev.score).toFixed(2) : null;
      const avgComp = compValues.length
        ? compValues.reduce((sum, v) => sum + v, 0) / compValues.length
        : null;
      const compText = (val) =>
        val == null
          ? "—"
          : val >= 4.5
            ? "Xuất sắc"
            : val >= 3.5
              ? "Tốt"
              : val >= 2.5
                ? "Khá"
                : val >= 1.5
                  ? "Trung bình"
                  : "Cần kèm thêm";
      const trendHtml =
        delta === null
          ? '<span class="pp-kpi-sub">Cần ≥2 buổi chấm điểm</span>'
          : delta > 0
            ? `<span class="pp-trend up">▲ +${delta.toFixed(1)} điểm so với buổi trước</span>`
            : delta < 0
              ? `<span class="pp-trend down">▼ ${delta.toFixed(1)} điểm so với buổi trước</span>`
              : '<span class="pp-trend flat">● Giữ ổn định phong độ</span>';

      const pts = graded.slice(-12);
      let chartHtml = "";
      if (pts.length) {
        const W = 640, H = 216, padL = 38, padR = 20, padT = 22, padB = 38;
        const plotW = W - padL - padR;
        const plotH = H - padT - padB;
        const xFor = (i) => (pts.length === 1 ? padL + plotW / 2 : padL + (i / (pts.length - 1)) * plotW);
        const yFor = (v) => padT + plotH - (Math.max(0, Math.min(10, v)) / 10) * plotH;
        const ticks = [0, 2.5, 5, 7.5, 10];
        const gridLines = ticks
          .map((t) => {
            const y = yFor(t).toFixed(1);
            return `<line x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}" stroke="#e2e8f0" stroke-dasharray="${t === 0 ? "" : "3 3"}"/><text x="${padL - 8}" y="${Number(y) + 4}" text-anchor="end" class="pp-axis-lbl">${t % 1 === 0 ? t : t.toFixed(1)}</text>`;
          })
          .join("");
        const scoreCoords = pts.map((p, i) => ({ x: xFor(i), y: yFor(p.score), ...p }));
        const linePath = scoreCoords
          .map((c, i) => `${i === 0 ? "M" : "L"}${c.x.toFixed(1)},${c.y.toFixed(1)}`)
          .join(" ");
        const areaPath =
          pts.length >= 2
            ? `${linePath} L${scoreCoords[scoreCoords.length - 1].x.toFixed(1)},${yFor(0).toFixed(1)} L${scoreCoords[0].x.toFixed(1)},${yFor(0).toFixed(1)} Z`
            : "";
        const compCoords = scoreCoords.filter((c) => c.comp !== null);
        const compLine =
          compCoords.length >= 2
            ? `<path d="${compCoords.map((c, i) => `${i === 0 ? "M" : "L"}${c.x.toFixed(1)},${yFor(c.comp * 2).toFixed(1)}`).join(" ")}" fill="none" stroke="#6366f1" stroke-width="2" stroke-dasharray="5 4" stroke-linecap="round"/>`
            : "";
        const compDots = compCoords
          .map(
            (c) =>
              `<circle cx="${c.x.toFixed(1)}" cy="${yFor(c.comp * 2).toFixed(1)}" r="3.2" fill="#6366f1"><title>${esc(c.date)} · Mức tiếp thu: ${esc(compText(c.comp))} (${c.comp}/5)</title></circle>`,
          )
          .join("");
        const dots = scoreCoords
          .map((c) => {
            const lblY = Math.max(padT + 10, c.y - 10);
            return `<g>
              <circle cx="${c.x.toFixed(1)}" cy="${c.y.toFixed(1)}" r="5" fill="#0d9488" stroke="#ffffff" stroke-width="2"><title>${esc(c.date)} · ${esc(c.course)} · Điểm: ${c.score.toFixed(1)}/10${c.comp ? ` · Tiếp thu: ${compText(c.comp)}` : ""}</title></circle>
              <text x="${c.x.toFixed(1)}" y="${lblY.toFixed(1)}" text-anchor="middle" class="pp-val-lbl">${c.score % 1 === 0 ? c.score.toFixed(0) : c.score.toFixed(1)}</text>
              <text x="${c.x.toFixed(1)}" y="${H - 12}" text-anchor="middle" class="pp-axis-lbl">${esc(c.shortDate)}</text>
            </g>`;
          })
          .join("");
        chartHtml = `<div class="pp-chart-wrap">
          <div class="pp-chart-legend">
            <span><i class="pp-dot score"></i>Điểm bài tập (thang 10)</span>
            ${compCoords.length >= 2 ? '<span><i class="pp-dot comp"></i>Mức tiếp thu (thang 1–5)</span>' : ""}
            <span class="pp-legend-note">${pts.length} buổi chấm điểm gần nhất</span>
          </div>
          <svg class="pp-svg" viewBox="0 0 ${W} ${H}" role="img" aria-label="Biểu đồ tiến trình điểm bài tập của ${esc(currentStudent.hoTen)}">
            <defs>
              <linearGradient id="parentScoreGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#0d9488" stop-opacity="0.24"/>
                <stop offset="100%" stop-color="#0d9488" stop-opacity="0.01"/>
              </linearGradient>
            </defs>
            ${gridLines}
            ${areaPath ? `<path d="${areaPath}" fill="url(#parentScoreGrad)"/>` : ""}
            ${compLine}
            ${pts.length >= 2 ? `<path d="${linePath}" fill="none" stroke="#0d9488" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>` : ""}
            ${compDots}
            ${dots}
          </svg>
        </div>`;
      } else {
        chartHtml = `<div class="pp-chart-empty">Các buổi đã ghi nhận chưa có điểm số bài tập. Biểu đồ điểm sẽ hiển thị ngay khi giáo viên chấm điểm.</div>`;
      }

      const pct = (n) => (total ? ((n / total) * 100).toFixed(1) : "0");
      container.innerHTML = `
        <div class="pp-head">
          <div>
            <h2>Biểu đồ tiến trình học tập · ${esc(currentStudent.hoTen)}</h2>
            <p class="pp-sub">Tổng hợp từ ${total} buổi học đã ghi sổ (${graded.length} buổi có điểm chấm bài).</p>
          </div>
        </div>
        <div class="pp-kpis">
          <div class="pp-kpi">
            <span class="pp-kpi-lbl">Điểm trung bình</span>
            <strong class="pp-kpi-val">${avgScore !== null ? `${avgScore.toFixed(1)}<small>/10</small>` : "—"}</strong>
            <span class="pp-kpi-sub">${graded.length ? `Trên ${graded.length} buổi chấm điểm` : "Chưa có điểm"}</span>
          </div>
          <div class="pp-kpi">
            <span class="pp-kpi-lbl">Điểm gần nhất</span>
            <strong class="pp-kpi-val">${latest ? `${latest.score.toFixed(1)}<small>/10</small>` : "—"}</strong>
            ${trendHtml}
          </div>
          <div class="pp-kpi">
            <span class="pp-kpi-lbl">Tỷ lệ chuyên cần</span>
            <strong class="pp-kpi-val">${attendanceRate}%</strong>
            <span class="pp-kpi-sub">${attendedCount}/${total} buổi đi học${late ? ` (${late} đi muộn)` : ""}</span>
          </div>
          <div class="pp-kpi">
            <span class="pp-kpi-lbl">Mức tiếp thu TB</span>
            <strong class="pp-kpi-val">${esc(compText(avgComp))}</strong>
            <span class="pp-kpi-sub">${avgComp !== null ? `${avgComp.toFixed(1)}/5.0 · ${compValues.length} buổi` : "Chưa đánh giá"}</span>
          </div>
        </div>
        ${chartHtml}
        <div class="pp-attend-box">
          <div class="pp-attend-head">
            <strong>Phân bố chuyên cần (${total} buổi)</strong>
            <div class="pp-attend-legend">
              <span><i class="ok"></i>Có mặt (${present})</span>
              <span><i class="late"></i>Đi muộn (${late})</span>
              <span><i class="exc"></i>Vắng có phép (${excused})</span>
              <span><i class="unexc"></i>Vắng không phép (${unexcused})</span>
            </div>
          </div>
          <div class="pp-attend-bar" role="img" aria-label="Có mặt ${present}, đi muộn ${late}, vắng có phép ${excused}, vắng không phép ${unexcused}">
            ${present ? `<span class="ok" style="width:${pct(present)}%" title="Có mặt: ${present} buổi"></span>` : ""}
            ${late ? `<span class="late" style="width:${pct(late)}%" title="Đi muộn: ${late} buổi"></span>` : ""}
            ${excused ? `<span class="exc" style="width:${pct(excused)}%" title="Vắng có phép: ${excused} buổi"></span>` : ""}
            ${unexcused ? `<span class="unexc" style="width:${pct(unexcused)}%" title="Vắng không phép: ${unexcused} buổi"></span>` : ""}
          </div>
        </div>
      `;
    }
    function renderLearning() {
      const list = notes();
      renderProgressChart(list);
      $("learningTableBody").innerHTML =
        list
          .map(
            (row) =>
              `<tr><td><strong>${esc(row.course)}</strong><span class="parent-cell-sub">${esc(row.date)}</span></td><td>${tag(row.attend, row.attend?.startsWith("Vắng") ? "w" : "ok")}</td><td>${esc(row.baiTap || "—")}${row.hanNop ? `<span class="parent-cell-sub">Hạn: ${esc(row.hanNop)}</span>` : ""}</td><td class="parent-money">${esc(row.score)}</td><td><span class="clamp-2" title="${esc(row.comment || "")}">${esc(row.comment || "—")}</span></td><td class="act-col">${documentLink(row.fileUrl)}</td></tr>`,
          )
          .join("") || emptyRow(6, "Chưa có kết quả buổi học.");
    }
    function transactionTag(row) {
      const labels = {
        khoi_tao: ["Khởi tạo", "i"],
        cho_xac_nhan: ["Chờ đối soát", "w"],
        da_xac_nhan: ["Đã xác nhận", "ok"],
        thanh_cong: ["Đã xác nhận", "ok"],
        that_bai: ["Thất bại", "r"],
        huy: ["Đã hủy", "r"],
        het_han: ["Hết hạn", "r"],
        hoan_tien: ["Hoàn tiền", "i"],
      };
      const [label, tone] = labels[row.status] || ["Đang xử lý", "i"];
      return tag(label, tone);
    }
    function renderBilling() {
      $("invoiceTableBody").innerHTML =
        invoices()
          .map((row) => {
            const remaining = Math.max(0, Number(row.must) - Number(row.paid));
            const pending = pendingPayment(row);
            const status = remaining === 0
              ? tag("Đã thanh toán", "ok")
              : pending
                ? tag("Chờ đối soát", "w")
                : tag(
                    row.status === "mot_phan"
                      ? "Đóng 1 phần"
                      : "Chưa đóng",
                    "w",
                  );
            const isManualPending = Boolean(pending && !["PAYOS", "SEPAY"].includes(pending.channel));
            const actionsHtml = loaded && remaining > 0
              ? isManualPending
                ? button("Xem đối soát", "invoice", row.id, "p")
                : `${button("Chi tiết", "invoice", row.id)}${button("Thanh toán QR", "pay", row.id, "p")}`
              : button("Chi tiết", "invoice", row.id);
            return `<tr><td><strong>${esc(row.course)}</strong><span class="parent-cell-sub"><span class="code-short">${esc(row.code)}</span></span></td><td class="parent-money">${money(row.must)}</td><td class="parent-money">${money(row.paid)}</td><td class="parent-money ${remaining ? "parent-due" : ""}">${money(remaining)}</td><td>${status}${row.deadline && row.deadline !== "—" ? `<span class="parent-cell-sub">Hạn: ${esc(row.deadline)}</span>` : ""}</td><td class="act-col"><div class="act-row">${actionsHtml}</div></td></tr>`;
          })
          .join("") || emptyRow(6, "Chưa có hóa đơn học phí được phát hành.");
      const invoiceCodes = new Set(invoices().map((row) => row.code));
      const transactions = data.transactions.filter(
        (row) =>
          String(row.studentId) === childId || invoiceCodes.has(row.invCode),
      );
      $("transactionHistoryTableBody").innerHTML =
        transactions
          .map(
            (row) =>
              `<tr><td><strong class="code-short">${esc(row.code)}</strong><span class="parent-cell-sub">${esc(row.invCode)}</span></td><td>${esc(providerName(row.channel))}${row.ref && row.ref !== "—" ? `<span class="parent-cell-sub code-short">${esc(row.ref)}</span>` : ""}</td><td class="parent-money">${money(row.amount)}</td><td><small>${esc(row.time)}</small></td><td>${transactionTag(row)}</td></tr>`,
          )
          .join("") || emptyRow(5, "Chưa có giao dịch thanh toán.");
    }
    function providerName(value) {
      return (
        {
          VIETQR_NAPAS: "Chuyển khoản",
          VNPAY_GATEWAY: "VNPay",
          MOMO_BUSINESS: "MoMo",
        }[value] || value
      );
    }
    function renderLeave() {
      const rows = data.leaveRequests.filter(
        (row) => String(row.studentId) === childId,
      );
      $("leaveHistoryTableBody").innerHTML =
        rows
          .map(
            (row) =>
              `<tr><td><strong>${esc(row.session)}</strong><span class="parent-cell-sub code-short">${esc(row.code)}</span></td><td><span class="clamp-2" title="${esc(row.reason || "")}">${esc(row.reason)}</span></td><td><small>${esc(row.date)}</small></td><td>${tag(row.status, row.status === "Đã duyệt" ? "ok" : row.status === "Từ chối" ? "r" : "w")}</td><td><span class="clamp-2">${esc(row.feedback || "—")}</span></td></tr>`,
          )
          .join("") || emptyRow(5, "Chưa có đơn xin nghỉ học.");
    }
    function renderNotifications() {
      const unread = notifications.filter((row) => !row.daDoc).length;
      const badge = $("notificationCount");
      if (badge) {
        badge.textContent = unread > 99 ? "99+" : String(unread);
        badge.style.display = unread > 0 ? "grid" : "none";
      }
      if ($("btnMarkAllRead")) $("btnMarkAllRead").disabled = unread === 0;
      if ($("parentReadAll")) $("parentReadAll").disabled = unread === 0;
      const toItem = (row) => ({
        id: row.id,
        title: row.tieuDe,
        desc: row.noiDung || "",
        timestamp: row.createdAt,
        unread: !row.daDoc,
        attrs: !row.daDoc
          ? `data-action="read" data-id="${esc(row.id)}" title="Bấm để đánh dấu đã đọc"`
          : "",
      });
      const allItems = notifications.map(toItem);
      $("parentNotificationPreview").innerHTML = window.ECNotif.renderGroupedHtml(allItems.slice(0, 8));
      $("notificationsListContainer").innerHTML = `<div class="parent-notif-full">${window.ECNotif.renderGroupedHtml(allItems)}</div>`;
    }
    function render() {
      renderChildren();
      renderProposals();
      renderDashboard();
      renderCalendar();
      renderLearning();
      renderBilling();
      renderLeave();
      renderNotifications();
    }
    function selectChild(id) {
      if (!data.students.some((row) => String(row.id) === String(id))) return;
      childId = String(id);
      localStorage.setItem(AppConfig.STORAGE_KEYS.CURRENT_STUDENT_ID, childId);
      render();
    }
    function closeMenu() {
      $("parent-sidebar").classList.remove("open");
      $("parent-backdrop").hidden = true;
      $("parent-menu").setAttribute("aria-expanded", "false");
    }
    function showNotifications(open) {
      $("parentNotificationPanel").hidden = !open;
      $("parent-bell").setAttribute("aria-expanded", String(open));
    }
    function showScreen() {
      const key = location.hash.split("/").pop();
      const aliases = {
        learning: "homework",
        tuition: "billing",
        history: "billing",
      };
      const candidate =
        aliases[key] || String(key || "").replace(/^parent-/, "");
      activeScreen = [
        "dash",
        "schedule",
        "homework",
        "billing",
        "leave",
        "notifications",
      ].includes(candidate)
        ? candidate
        : "dash";
      document.querySelectorAll("[data-screen]").forEach((element) => {
        element.hidden = element.dataset.screen !== activeScreen;
      });
      const screen = document.querySelector(`[data-screen="${activeScreen}"]`);
      screen.querySelector(".pg-head").after($("parentChildBar"));
      $("parentChildBar").hidden = activeScreen === "notifications";
      $("parentChildBar").after($("parentNoChildren"));
      $("parentNoChildren").after($("parentProposalBanner"));
      $("parentProposalBanner").hidden = activeScreen !== "dash";
      document.querySelectorAll("#parent-nav [data-tab]").forEach((element) => {
        const selected = element.dataset.tab === activeScreen;
        element.classList.toggle("on", selected);
        if (selected) element.setAttribute("aria-current", "page");
        else element.removeAttribute("aria-current");
      });
      closeMenu();
      showNotifications(false);
      $("parentAccountMenu").open = false;
      const title = screen.querySelector("h1").textContent;
      document.title = `${title} · EduCenter`;
      if (activeScreen === "schedule") ensureCalendarRangeLoaded();
      scheduleBillingAutoSync();
    }
    function scheduleBillingAutoSync() {
      clearTimeout(billingAutoTimer);
      billingAutoTimer = null;
      if (!loaded || activeScreen !== "billing" || dialog.open || document.hidden)
        return;
      const hasPending = invoices().some((inv) => {
        const remaining = Math.max(0, Number(inv.must) - Number(inv.paid));
        return remaining > 0 && pendingPayment(inv);
      });
      if (!hasPending) return;
      billingAutoTimer = setTimeout(async () => {
        if (activeScreen !== "billing" || dialog.open || document.hidden || loading) {
          scheduleBillingAutoSync();
          return;
        }
        const beforePaid = new Set(
          invoices()
            .filter((inv) => Math.max(0, Number(inv.must) - Number(inv.paid)) === 0)
            .map((inv) => inv.id),
        );
        await loadData();
        const newlyPaid = invoices().find(
          (inv) =>
            !beforePaid.has(inv.id) &&
            Math.max(0, Number(inv.must) - Number(inv.paid)) === 0,
        );
        if (newlyPaid) {
          notify(`Hóa đơn ${newlyPaid.code} đã được xác nhận thanh toán!`);
        }
      }, 8000);
    }
    function closeDialog() {
      if (dialog.dataset.busy !== "true") dialog.close();
    }
    function openDialog(
      title,
      body,
      onSubmit,
      submitLabel = "Xác nhận",
      extraActions = "",
    ) {
      dialog.dataset.busy = "false";
      $("parent-dialog-content").innerHTML =
        `<div class="parent-dialog-head"><h2 id="parent-dialog-title">${esc(title)}</h2>${button("✕", "dialog-close")}</div><form id="parentDialogForm"><div class="parent-dialog-body">${body}<p class="parent-dialog-error" id="parentDialogError" role="alert"></p></div><div class="parent-dialog-foot">${extraActions}${button(onSubmit ? "Hủy" : "Đóng", "dialog-close")}${onSubmit ? `<button class="btn p" type="submit">${esc(submitLabel)}</button>` : ""}</div></form>`;
      $("parentDialogForm").addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!onSubmit || dialog.dataset.busy === "true") return;
        const values = Object.fromEntries(new FormData(event.target));
        dialog.dataset.busy = "true";
        event.submitter.disabled = true;
        $("parentDialogError").textContent = "";
        try {
          await onSubmit(values);
          dialog.close();
        } catch (error) {
          $("parentDialogError").textContent =
            error.message || "Không thể xử lý yêu cầu.";
        } finally {
          dialog.dataset.busy = "false";
          if (event.submitter.isConnected) event.submitter.disabled = false;
        }
      });
      if (!dialog.open) dialog.showModal();
    }
    function openSession(id) {
      const row = sessions().find(
        (session) => String(session.buoiHocId) === String(id),
      );
      if (!row) return;
      const note = notes().find((record) => record.buoiHocId === row.buoiHocId);
      const summary =
        item("Khóa học", esc(row.course)) +
        item("Thời gian", esc(`${row.date} · ${row.time}`)) +
        item("Người dạy", esc(row.teacher)) +
        item("Địa điểm", esc(row.room)) +
        (row.loai === "bu" ? item("Loại buổi", tag("Học bù", "purple")) : "") +
        item("Trạng thái", tag(row.status)) +
        (row.chuDe ? item("Chủ đề", esc(row.chuDe)) : "") +
        (row.noiDung ? item("Nội dung", `<span class="parent-body-copy">${esc(row.noiDung)}</span>`) : "") +
        (row.baiTap ? item("Bài tập", esc(row.baiTap)) : "") +
        (row.ghiChuTaiLieu ? item("Chuẩn bị", `<span class="parent-body-copy">${esc(row.ghiChuTaiLieu)}</span>`) : "") +
        (note?.attend ? item("Chuyên cần", tag(note.attend, note.attend.startsWith("Vắng") ? "w" : "ok")) : "");
      const canRequestLeave = availableSessions(childId).some(
        (s) => String(s.buoiHocId) === String(row.buoiHocId),
      );
      const actions = canRequestLeave
        ? button("Xin nghỉ buổi này", "leave-session", row.buoiHocId, "warn")
        : "";
      const fileHtml = row.fileUrl
        ? `<div style="margin-top:12px">${documentLink(row.fileUrl, row.fileName || "")}</div>`
        : "";
      openDialog(
        "Chi tiết buổi học",
        `<div class="parent-summary">${summary}</div>${fileHtml}`,
        null,
        "",
        actions,
      );
    }
    function availableSessions(id) {
      const existing = new Set(
        data.leaveRequests
          .filter(
            (row) =>
              String(row.studentId) === String(id) &&
              ["Chờ giáo vụ duyệt", "Đã duyệt"].includes(row.status),
          )
          .map((row) => row.buoiHocId),
      );
      const merged = new Map();
      const source = Array.isArray(data.leaveEligibleSessions?.[id])
        ? [...data.leaveEligibleSessions[id], ...(data.schedules[id] || [])]
        : data.schedules[id] || [];
      for (const row of source) {
        if (!merged.has(row.buoiHocId)) merged.set(row.buoiHocId, row);
      }
      return [...merged.values()]
        .filter(
          (row) =>
            row.canLeave === true &&
            sessionStart(row) > serverNow.getTime() &&
            !existing.has(row.buoiHocId),
        )
        .sort((left, right) => sessionStart(left) - sessionStart(right));
    }
    function openLeave(sessionId = "") {
      if (!student() || !loaded) return;
      const studentOptions = data.students
        .map(
          (row) =>
            `<option value="${esc(row.id)}" ${String(row.id) === childId ? "selected" : ""}>${esc(row.hoTen)}</option>`,
        )
        .join("");
      openDialog(
        "Gửi đơn xin nghỉ học",
        `<div id="leaveEmptyNote" class="ec-info-box" hidden style="margin-bottom:10px">Hiện chưa có buổi học sắp tới có thể gửi đơn xin nghỉ.</div><label>Học viên<select name="hocVienId" id="leaveKid" required>${studentOptions}</select></label><label>Buổi học cần xin nghỉ<select name="buoiHocId" id="leaveSession" required></select></label><label>Lý do xin nghỉ<textarea name="lyDo" rows="3" maxlength="500" required placeholder="Nhập lý do nghỉ học"></textarea></label>`,
        async (values) => {
          if (!values.buoiHocId) {
            throw new Error("Vui lòng chọn buổi học cần xin nghỉ.");
          }
          await HttpService.post("/people/parents/leave-requests", {
            hocVienId: Number(values.hocVienId),
            buoiHocId: Number(values.buoiHocId),
            lyDo: values.lyDo.trim(),
          });
          await loadData();
          selectChild(values.hocVienId);
          location.hash = "/parent/parent-leave";
          notify("Đã gửi đơn xin nghỉ đến Giáo vụ.");
        },
        "Gửi đơn",
      );
      const fillSessions = () => {
        const rows = availableSessions($("leaveKid").value);
        const sessionSelect = $("leaveSession");
        const submitBtn = $("parentDialogForm")?.querySelector(
          'button[type="submit"]',
        );
        const emptyNote = $("leaveEmptyNote");
        if (!rows.length) {
          sessionSelect.innerHTML =
            '<option value="">Không có buổi học phù hợp</option>';
          sessionSelect.disabled = true;
          if (submitBtn) submitBtn.disabled = true;
          if (emptyNote) emptyNote.hidden = false;
          $("parentDialogError").textContent = "";
          return;
        }
        sessionSelect.disabled = false;
        if (submitBtn) submitBtn.disabled = false;
        if (emptyNote) emptyNote.hidden = true;
        sessionSelect.innerHTML =
          '<option value="">Chọn buổi học</option>' +
          rows
            .map(
              (row) =>
                `<option value="${esc(row.buoiHocId)}">${esc(row.date)} · ${esc(row.time)} · ${esc(row.course)}</option>`,
            )
            .join("");
        $("parentDialogError").textContent = "";
      };
      $("leaveKid").addEventListener("change", fillSessions);
      fillSessions();
      if (sessionId) $("leaveSession").value = sessionId;
    }
    function buildQrPaymentCard(quote) {
      const bank = quote.bank;
      const qrRow = (label, valueHtml) =>
        `<div class="parent-qr-row"><span class="pqr-lbl">${esc(label)}</span><span class="pqr-val">${valueHtml}</span></div>`;
      const copyBtn = (val, title) =>
        `<button type="button" class="pqr-copy-btn" data-action="copy-text" data-copy="${esc(val)}" title="${esc(title)}">Chép</button>`;
      return `<div class="parent-qr-card">
        <div class="parent-qr-frame">
          <span class="parent-qr-badge">${bank.isDemo ? "DEMO · KHÔNG CHUYỂN TIỀN" : "VIETQR · NAPAS 247"}</span>
          <div class="parent-qr-visual">${quote.qrDataUrl ? `<img src="${esc(quote.qrDataUrl)}" alt="Mã chuyển khoản học phí">` : "<p>Tài khoản minh họa. Admin cần chọn tài khoản ngân hàng thật để tạo mã chuyển tiền.</p>"}</div>
        </div>
        <div class="parent-qr-meta">
          <div class="parent-qr-meta-title">Thông tin chuyển khoản</div>
          ${qrRow("Ngân hàng", `<strong>${esc(bank.bankName)}</strong>`)}
          ${qrRow("Số tài khoản", `<strong class="pqr-mono">${esc(bank.accountNo)}</strong>${bank.isDemo ? "" : copyBtn(bank.accountNo, "Sao chép số tài khoản")}`)}
          ${qrRow("Chủ tài khoản", `<strong>${esc(bank.accountName)}</strong>`)}
          ${qrRow("Số tiền", `<strong class="pqr-amount">${money(quote.amount)}</strong>`)}
          ${qrRow("Nội dung CK", `<span class="pqr-memo-pill">${esc(quote.memo)}</span>${copyBtn(quote.memo, "Sao chép nội dung chuyển khoản")}`)}
        </div>
      </div>`;
    }
    let paymentPoll = null;
    let paymentVisHandler = null;
    function stopPaymentPolling() {
      clearTimeout(paymentPoll);
      paymentPoll = null;
      if (paymentVisHandler) {
        document.removeEventListener("visibilitychange", paymentVisHandler);
        paymentVisHandler = null;
      }
    }
    function clockNow() {
      return new Intl.DateTimeFormat("vi-VN", {
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        timeZone: "Asia/Ho_Chi_Minh",
      }).format(new Date());
    }
    async function showPayos(invoiceId, summary, invoiceObj = null) {
      stopPaymentPolling();
      const quote=(await HttpService.post(`/people/parents/invoices/${invoiceId}/checkout`,{})).data;
      const isSepay = quote.mode === 'sepay';
      const title = isSepay ? 'Thanh toán học phí tự động (SePay)' : 'Thanh toán học phí qua payOS';
      const note = isSepay
        ? 'Quét mã QR bằng ứng dụng ngân hàng, giữ nguyên số tiền và nội dung chuyển khoản. Hệ thống tự động xác nhận ngay khi tiền vào tài khoản.'
        : 'Chuyển đúng số tiền và giữ nguyên nội dung. Hệ thống chỉ xác nhận khi đối soát được giao dịch thực tế từ payOS.';
      const portalLink = quote.checkoutUrl
        ? `<div class="pay-portal-link-row"><a class="btn p" href="${esc(quote.checkoutUrl)}" target="_blank" rel="noopener noreferrer">Mở cổng payOS</a></div>`
        : '';
      const invCode = invoiceObj?.code || `#${invoiceId}`;
      const invCourse = invoiceObj?.course || 'Học phí trọn khóa';
      const invStudent = student()?.hoTen || '—';
      const headerStrip = `<div class="parent-qr-invoice-strip">
        <div class="pqi-left">
          <div><span class="pqi-code">${esc(invCode)}</span><span class="pqi-course">${esc(invCourse)}</span></div>
          <div class="pqi-student">Học viên: <strong>${esc(invStudent)}</strong></div>
        </div>
        <div class="pqi-total"><small>Cần thanh toán</small><strong>${money(quote.amount)}</strong></div>
      </div>`;
      const renderWaitingStatus = (kind, heading, sub) => {
        const box = $('payosStateBox');
        if (!box) return;
        const cls = kind === 'waiting' ? 'is-waiting' : (kind === 'warn' ? 'is-warn' : 'is-error');
        if (box.dataset.kind === kind && $('payosState') && $('payosSub')) {
          $('payosState').textContent = heading;
          $('payosSub').textContent = sub;
          return;
        }
        box.dataset.kind = kind;
        box.className = `pay-status-box ${cls}`;
        const iconHtml = kind === 'waiting'
          ? '<span class="pay-spinner" aria-hidden="true"></span>'
          : `<span class="pay-status-ico" aria-hidden="true">${kind === 'warn' ? '!' : '✕'}</span>`;
        const left = box.querySelector('.pay-status-left');
        if (left) left.innerHTML = `${iconHtml}<div class="pay-status-copy"><strong id="payosState">${esc(heading)}</strong><small id="payosSub">${esc(sub)}</small></div>`;
      };
      const renderSuccessView = (remaining) => {
        const bodyEl = $('payosStage');
        if (!bodyEl) return;
        bodyEl.innerHTML = `<div class="pay-success-view" role="status" aria-live="polite">
          <div class="pay-success-badge" aria-hidden="true">
            <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <h3 class="pay-success-title">Thanh toán thành công!</h3>
          <p class="pay-success-sub">Hệ thống đã tự động xác nhận khoản thu và cập nhật trạng thái hóa đơn.</p>
          <div class="pay-success-receipt">
            <div class="psr-row"><span>Mã hóa đơn</span><strong>${esc(invCode)}</strong></div>
            <div class="psr-row"><span>Học viên</span><strong>${esc(invStudent)}</strong></div>
            <div class="psr-row"><span>Khóa học</span><strong>${esc(invCourse)}</strong></div>
            <div class="psr-row"><span>Số tiền đã nhận</span><strong class="psr-paid">${money(quote.amount)}</strong></div>
            <div class="psr-row"><span>Trạng thái</span><span class="pay-success-pill">✓ Đã thanh toán</span></div>
            <div class="psr-row"><span>Còn phải thu</span><strong>${money(remaining)}</strong></div>
          </div>
        </div>`;
        const foot = dialog.querySelector('.parent-dialog-foot');
        if (foot) {
          foot.innerHTML = `${button('In biên lai', 'print')}<button class="btn p" type="button" data-action="dialog-close">Hoàn tất</button>`;
        }
      };
      openDialog(
        title,
        `<div id="payosStage">${headerStrip}<div id="payosQr">${buildQrPaymentCard(quote)}<p class="parent-payment-note">${note}</p>${portalLink}</div><div id="payosStateBox" data-kind="waiting" class="pay-status-box is-waiting" role="status" aria-live="polite"><div class="pay-status-left"><span class="pay-spinner" aria-hidden="true"></span><div class="pay-status-copy"><strong id="payosState">Đang chờ ngân hàng xác nhận thanh toán…</strong><small id="payosSub">Tự động cập nhật sau 2–5 giây khi chuyển khoản thành công · Giữ nguyên màn hình này.</small></div></div><button class="btn sm" type="button" id="payosCheck">Kiểm tra ngay</button></div></div>`,
        null,
      );
      let checking=false;
      let stopped=false;
      let startedAt=Date.now();
      const scheduleNext=()=>{
        clearTimeout(paymentPoll);
        if(stopped||!dialog.open||!$('payosStateBox')||document.hidden)return;
        const elapsed=Date.now()-startedAt;
        const delay=elapsed>120000?6000:3000;
        paymentPoll=setTimeout(()=>update(false),delay);
      };
      const update=async(actual=false)=>{
        if(stopped||checking||!dialog.open||!$('payosStateBox'))return;
        checking=true;
        clearTimeout(paymentPoll);
        const control=$('payosCheck');
        if(actual && control) {
          startedAt=Date.now();
          control.disabled=true;
          control.textContent='Đang kiểm tra…';
        }
        try {
          const state=(await (actual?HttpService.post(`/people/parents/invoices/${invoiceId}/check-payment`,{}):HttpService.get(`/people/parents/invoices/${invoiceId}/payment-status`))).data;
          if(!$('payosStateBox')?.isConnected)return;
          if(state.paid){
            stopped=true;
            stopPaymentPolling();
            renderSuccessView(state.remaining);
            await loadData();
            return;
          }
          if(['huy','het_han','that_bai'].includes(state.status)) {
            stopped=true;
            stopPaymentPolling();
            if($('payosQr')) $('payosQr').hidden=true;
            if(control) control.hidden=true;
            renderWaitingStatus('error', 'Yêu cầu thanh toán đã hủy hoặc hết hiệu lực', 'Không dùng mã QR cũ; hãy đóng và mở lại hóa đơn để lấy mã QR mới.');
            await loadData();
            return;
          }
          if(state.review) {
            renderWaitingStatus('warn', 'Giao dịch cần Admin đối soát', `${state.review} · Đã kiểm tra lúc ${clockNow()}`);
          } else {
            renderWaitingStatus('waiting', 'Đang chờ ngân hàng xác nhận thanh toán…', `Tự động cập nhật khi ngân hàng báo có · Đã kiểm tra lúc ${clockNow()}.`);
          }
        }catch(error){
          if($('payosStateBox')?.isConnected) {
            renderWaitingStatus('warn', 'Chưa kiểm tra được trạng thái', error.message || 'Vui lòng bấm Kiểm tra ngay để thử lại.');
          }
        }
        finally{
          checking=false;
          if(control && control.isConnected) {
            control.disabled=false;
            control.textContent='Kiểm tra ngay';
          }
          if(!stopped) scheduleNext();
        }
      };
      $('payosCheck').addEventListener('click',()=>update(true));
      paymentVisHandler=()=>{
        if(!document.hidden && !stopped && dialog.open && $('payosStateBox')) {
          startedAt=Date.now();
          update(false);
        } else if(document.hidden) {
          clearTimeout(paymentPoll);
        }
      };
      document.addEventListener('visibilitychange', paymentVisHandler);
      dialog.addEventListener('close',()=>{ stopped=true; stopPaymentPolling(); scheduleBillingAutoSync(); },{once:true});
      await update(false);
    }

    function openEnrollCourse() {
      if (!loaded) return;
      const courses = Array.isArray(data.courses) ? data.courses : [];
      if (!courses.length) {
        notify("Hiện chưa có khóa học nào đang mở đăng ký.", true);
        return;
      }
      const studentOptions = data.students
        .map(
          (row) =>
            `<option value="${esc(row.id)}" ${String(row.id) === childId ? "selected" : ""}>${esc(row.hoTen)} (${esc(row.maHv)})</option>`,
        )
        .join("");
      const courseOptions = courses
        .map(
          (c) =>
            `<option value="${esc(c.id)}">${esc(c.ten)} — ${esc(money(c.hocPhi))} / trọn khóa</option>`,
        )
        .join("");
      openDialog(
        "Đăng ký khóa học",
        `<label>Học viên<select name="hocVienId" required>${studentOptions}</select></label><label>Khóa học<select name="khoaHocId" required>${courseOptions}</select></label><p class="parent-payment-note">Hệ thống tự tạo hóa đơn trọn khóa và mở mã QR thanh toán.</p>`,
        async (values) => {
          const res = await HttpService.post("/people/parents/enrollments", {
            hocVienId: Number(values.hocVienId),
            khoaHocId: Number(values.khoaHocId),
          });
          await loadData();
          selectChild(values.hocVienId);
          location.hash = "/parent/parent-billing";
          showScreen();
          const newInvId = res?.data?.hoaDon?.id;
          if (newInvId) {
            setTimeout(() => openInvoice(newInvId, true), 60);
          } else {
            notify("Đã đăng ký khóa học và tạo hóa đơn thành công.");
          }
        },
        "Đăng ký & Mở QR",
      );
    }

    async function openInvoice(id, payment = false) {
      const invoice = invoices().find((row) => String(row.id) === String(id));
      if (!invoice) return;
      const remaining = Math.max(
        0,
        Number(invoice.must) - Number(invoice.paid),
      );
      const summary =
        item("Hóa đơn", `<strong>${esc(invoice.code)}</strong>`) +
        item("Học viên", esc(student()?.hoTen)) +
        item("Khóa học", esc(invoice.course)) +
        item("Phải thu", money(invoice.must)) +
        item("Đã xác nhận thu", money(invoice.paid)) +
        item(
          "Còn lại",
          `<strong class="parent-due">${money(remaining)}</strong>`,
        );
      const pending=pendingPayment(invoice);
      const isManualPending = Boolean(pending && !['PAYOS', 'SEPAY'].includes(pending.channel));
      if (!payment || !remaining || isManualPending) {
        stopPaymentPolling();
        const waitingBox = pending && remaining > 0
          ? `<div id="manualPayStateBox" class="pay-status-box is-waiting" role="status" aria-live="polite"><div class="pay-status-left"><span class="pay-spinner" aria-hidden="true"></span><div class="pay-status-copy"><strong id="manualPayTitle">${isManualPending ? 'Đang chờ Admin đối soát chuyển khoản…' : 'Đang chờ ngân hàng xác nhận thanh toán tự động…'}</strong><small id="manualPaySub">${isManualPending ? 'Đã gửi thông báo chuyển khoản. Trạng thái sẽ tự động cập nhật ngay khi trung tâm xác nhận.' : 'Bấm Thanh toán QR để mở lại mã QR chuyển khoản, hoặc bấm Kiểm tra ngay sau khi đã chuyển.'}</small></div></div><button class="btn sm" type="button" id="manualPayCheck">Kiểm tra ngay</button></div>`
          : "";
        const detailAction = remaining <= 0
          ? button("In hóa đơn", "print")
          : isManualPending
            ? ""
            : button("Thanh toán QR", "pay", invoice.id, "p");
        openDialog(
          "Chi tiết hóa đơn",
          `<div id="manualPayStage"><div class="parent-summary">${summary}</div>${waitingBox}</div>`,
          null,
          "",
          detailAction,
        );
        if (pending && remaining > 0) {
          let manualStopped = false;
          let manualChecking = false;
          const scheduleManual = () => {
            clearTimeout(paymentPoll);
            if (manualStopped || !dialog.open || !$("manualPayStateBox") || document.hidden) return;
            paymentPoll = setTimeout(() => pollManual(false), 5000);
          };
          const pollManual = async (manualClick = false) => {
            if (manualStopped || manualChecking || !dialog.open || !$("manualPayStateBox")) return;
            manualChecking = true;
            clearTimeout(paymentPoll);
            const btn = $("manualPayCheck");
            if (manualClick && btn) {
              btn.disabled = true;
              btn.textContent = "Đang kiểm tra…";
            }
            try {
              const state = (await HttpService.get(`/people/parents/invoices/${Number(invoice.id)}/payment-status`)).data;
              if (!$("manualPayStateBox")?.isConnected) return;
              if (state.paid) {
                manualStopped = true;
                stopPaymentPolling();
                $("manualPayStage").innerHTML = `<div class="pay-success-view" role="status" aria-live="polite">
                  <div class="pay-success-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg></div>
                  <h3 class="pay-success-title">Đã xác nhận thanh toán!</h3>
                  <p class="pay-success-sub">Trung tâm đã đối soát khoản thu và cập nhật hoàn tất cho hóa đơn <strong>${esc(invoice.code)}</strong>.</p>
                </div>`;
                const foot = dialog.querySelector(".parent-dialog-foot");
                if (foot) {
                  foot.innerHTML = `${button("In hóa đơn", "print")}<button class="btn p" type="button" data-action="dialog-close">Hoàn tất</button>`;
                }
                await loadData();
                notify(`Hóa đơn ${invoice.code} đã được xác nhận thanh toán!`);
                return;
              }
              if ($("manualPaySub")) {
                $("manualPaySub").textContent = `Trung tâm đang đối soát khoản thu · Tự động cập nhật (kiểm tra lúc ${clockNow()}).`;
              }
            } catch {
              // Keep waiting quietly until next check
            } finally {
              manualChecking = false;
              if (btn && btn.isConnected) {
                btn.disabled = false;
                btn.textContent = "Kiểm tra ngay";
              }
              if (!manualStopped) scheduleManual();
            }
          };
          $("manualPayCheck")?.addEventListener("click", () => pollManual(true));
          paymentVisHandler = () => {
            if (!document.hidden && !manualStopped && dialog.open && $("manualPayStateBox")) pollManual(false);
            else if (document.hidden) clearTimeout(paymentPoll);
          };
          document.addEventListener("visibilitychange", paymentVisHandler);
          dialog.addEventListener("close", () => { manualStopped = true; stopPaymentPolling(); scheduleBillingAutoSync(); }, { once: true });
          scheduleManual();
        }
        return;
      }
      openDialog("Chuyển khoản học phí", '<p role="status">Đang tải thông tin ngân hàng…</p>', null);
      try {
        const quote = (await HttpService.get(`/people/parents/invoices/${Number(id)}/payment-qr`)).data;
        if(quote.automaticAvailable||['PAYOS', 'SEPAY'].includes(pending?.channel)) { await showPayos(Number(id),summary,invoice); return; }
        const manualStrip = `<div class="parent-qr-invoice-strip"><div class="pqi-left"><div><span class="pqi-code">${esc(invoice.code)}</span><span class="pqi-course">${esc(invoice.course)}</span></div><div class="pqi-student">Học viên: <strong>${esc(student()?.hoTen || "—")}</strong></div></div><div class="pqi-total"><small>Cần thanh toán</small><strong>${money(quote.amount)}</strong></div></div>`;
        openDialog("Chuyển khoản học phí", `${manualStrip}${buildQrPaymentCard(quote)}<p class="parent-payment-note">Chuyển đúng số tiền và nội dung, sau đó bấm xác nhận để Admin đối soát.</p>`, async () => {
          await HttpService.post("/people/parents/payments", {
            hoaDonId: Number(invoice.id), nhaCungCap: "VIETQR_NAPAS", soTien: quote.amount, paymentToken: quote.paymentToken,
          });
          await loadData();
          notify(quote.bank.isDemo ? "Đã gửi thông báo demo, chờ Admin đối soát." : "Đã gửi thông báo chuyển khoản, chờ Admin đối soát.");
        }, quote.bank.isDemo ? "Gửi thông báo demo" : "Xác nhận đã chuyển");
      } catch (error) {
        openDialog("Chuyển khoản học phí", `<p class="parent-dialog-error" role="alert">${esc(error.message)}</p>`, null);
      }
    }

    function respondToProposal(id, accepted) {
      const proposal = proposals.find((row) => String(row.id) === String(id));
      if (!proposal) return;
      const body = `<p>${accepted ? "Xác nhận đồng ý" : "Từ chối"} đề xuất <strong>${esc(proposal.tenNguoiDay)}</strong> cho ${esc(proposal.tenHocVien || proposal.hoTenLienHe)}?</p>${accepted ? "" : '<label>Lý do từ chối<textarea name="lyDo" rows="3" maxlength="255" required></textarea></label>'}`;
      openDialog(
        accepted ? "Xác nhận người dạy" : "Từ chối đề xuất",
        body,
        async (values) => {
          await HttpService.post(
            `/academic/admissions/proposals/${proposal.id}/respond`,
            {
              trangThai: accepted ? "dong_y" : "tu_choi",
              lyDo: values.lyDo?.trim() || null,
            },
          );
          await loadData();
          notify("Đã gửi phản hồi đề xuất đến Giáo vụ.");
        },
      );
    }
    function exportParentScheduleIcs() {
      const currentStudent = student();
      if (!currentStudent) {
        notify("Chưa chọn học sinh để xuất lịch.", true);
        return;
      }
      const active = sessions().filter(
        (row) => !["huy", "doi"].includes(row.trangThai),
      );
      const events = active
        .map((row) => {
          const ymd = dateKey(row.ngay || row.date);
          const parts = String(row.time || "").split(/\s*[-–]\s*/);
          const startTime = (row.gioBatDau || parts[0] || "").slice(0, 5);
          const endTime = (row.gioKetThuc || parts[1] || "").slice(0, 5);
          return {
            uid: `ec-parent-${currentStudent.id}-${row.buoiHocId || ymd}@educenter.erp`,
            date: ymd,
            startTime,
            endTime,
            summary: `${row.loai === "bu" ? "[Học bù] " : ""}${row.course || "Buổi học"} (${currentStudent.hoTen})`,
            location: row.room || "EduCenter",
            description: [
              `Học viên: ${currentStudent.hoTen}`,
              row.teacher ? `Người dạy: ${row.teacher}` : "",
              row.room ? `Địa điểm / Link: ${row.room}` : "",
              row.chuDe ? `Chủ đề: ${row.chuDe}` : "",
            ]
              .filter(Boolean)
              .join("\n"),
          };
        })
        .filter((ev) => ev.date && ev.startTime && ev.endTime);

      if (!events.length) {
        notify("Chưa có buổi học hiệu lực để xuất lịch (.ics).", true);
        return;
      }
      const slug = String(currentStudent.maHv || currentStudent.id || "hoc-vien")
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, "-");
      const res = window.ECCalendarExport?.download(
        `lich-hoc-${slug}-${dayKey(serverNow)}.ics`,
        events,
        `Lịch học ${currentStudent.hoTen} · EduCenter`,
      );
      if (res?.ok) {
        notify(`Đã xuất ${res.count} buổi học (${res.filename}).`);
      } else {
        notify("Không thể tạo tệp lịch (.ics).", true);
      }
    }

    function openProgressPrintSheet() {
      const currentStudent = student();
      if (!currentStudent) {
        notify("Chưa chọn học sinh để in phiếu học tập.", true);
        return;
      }
      const list = notes();
      if (!list.length) {
        notify("Chưa có buổi học đã ghi sổ để xuất phiếu báo kết quả.", true);
        return;
      }
      let present = 0, late = 0, excused = 0, unexcused = 0;
      const scores = [];
      const compValues = [];
      list.forEach((row) => {
        if (row.attend === "Có mặt") present++;
        else if (row.attend === "Đi muộn") late++;
        else if (row.attend === "Vắng có phép") excused++;
        else if (row.attend === "Vắng không phép") unexcused++;
        const s =
          typeof row.diemSo === "number" && Number.isFinite(row.diemSo)
            ? row.diemSo
            : row.score && row.score !== "—" && Number.isFinite(Number(row.score))
              ? Number(row.score)
              : null;
        if (s !== null) scores.push(s);
        if (typeof row.mucTiepThuSo === "number" && row.mucTiepThuSo >= 1 && row.mucTiepThuSo <= 5) {
          compValues.push(row.mucTiepThuSo);
        }
      });
      const total = list.length;
      const attended = present + late;
      const attRate = Math.round((attended / total) * 100);
      const avgScore = scores.length
        ? (scores.reduce((a, b) => a + b, 0) / scores.length).toFixed(1)
        : "—";
      const avgComp = compValues.length
        ? compValues.reduce((a, b) => a + b, 0) / compValues.length
        : null;
      const compLabel =
        avgComp === null
          ? "Chưa đánh giá"
          : avgComp >= 4.5
            ? "Xuất sắc"
            : avgComp >= 3.5
              ? "Tốt"
              : avgComp >= 2.5
                ? "Khá"
                : avgComp >= 1.5
                  ? "Trung bình"
                  : "Cần kèm thêm";

      const chartEl = $("parentProgressCard")?.querySelector(".pp-chart-wrap");
      const attendEl = $("parentProgressCard")?.querySelector(".pp-attend-box");
      const chartCloneHtml = chartEl
        ? chartEl.outerHTML
            .replace(/id="parentScoreGrad"/g, 'id="parentScoreGradPrint"')
            .replace(/url\(#parentScoreGrad\)/g, "url(#parentScoreGradPrint)")
        : "";
      const attendCloneHtml = attendEl ? attendEl.outerHTML : "";

      const rowsHtml = list
        .map(
          (row) => `
          <tr>
            <td><strong>${esc(row.date)}</strong><span class="parent-cell-sub">${esc(row.course)}</span></td>
            <td>${esc(row.attend || "—")}</td>
            <td class="parent-money">${esc(row.score || "—")}</td>
            <td>${esc(row.baiTap || "—")}${row.hanNop ? `<span class="parent-cell-sub">Hạn: ${esc(row.hanNop)}</span>` : ""}</td>
            <td>${esc(row.comment || "—")}</td>
          </tr>`,
        )
        .join("");

      const printedAt = displayDate(dayKey(serverNow));
      const sheetHtml = `
        <div class="pp-print-sheet">
          <div class="pp-sheet-header">
            <div>
              <div class="pp-sheet-brand">EDUCENTER ERP</div>
              <h3 class="pp-sheet-title">PHIẾU BÁO KẾT QUẢ HỌC TẬP</h3>
              <p class="pp-sheet-sub">Báo cáo tổng hợp chuyên cần, điểm bài tập và nhận xét giảng dạy</p>
            </div>
            <div class="pp-sheet-meta">
              <div><span>Ngày xuất phiếu</span><strong>${esc(printedAt)}</strong></div>
              <div><span>Tổng số buổi ghi sổ</span><strong>${total} buổi</strong></div>
            </div>
          </div>

          <div class="pp-sheet-student">
            <div><span>Học viên</span><strong>${esc(currentStudent.hoTen)}</strong></div>
            <div><span>Mã học viên</span><strong>${esc(currentStudent.maHv || "—")}</strong></div>
            <div><span>Khối / Trường</span><strong>${esc([currentStudent.tenCapLop, currentStudent.truong].filter(Boolean).join(" · ") || "—")}</strong></div>
            <div><span>Phụ huynh</span><strong>${esc(account.hoTen || account.username)}</strong></div>
          </div>

          <div class="pp-kpis pp-sheet-kpis">
            <div class="pp-kpi">
              <span class="pp-kpi-lbl">Điểm trung bình</span>
              <strong class="pp-kpi-val">${avgScore !== "—" ? `${avgScore}<small>/10</small>` : "—"}</strong>
              <span class="pp-kpi-sub">${scores.length ? `Trên ${scores.length} buổi chấm điểm` : "Chưa có điểm"}</span>
            </div>
            <div class="pp-kpi">
              <span class="pp-kpi-lbl">Tỷ lệ chuyên cần</span>
              <strong class="pp-kpi-val">${attRate}%</strong>
              <span class="pp-kpi-sub">${attended}/${total} buổi (Có mặt ${present}, Trễ ${late})</span>
            </div>
            <div class="pp-kpi">
              <span class="pp-kpi-lbl">Mức tiếp thu TB</span>
              <strong class="pp-kpi-val">${esc(compLabel)}</strong>
              <span class="pp-kpi-sub">${avgComp !== null ? `${avgComp.toFixed(1)}/5.0` : "Đang cập nhật"}</span>
            </div>
            <div class="pp-kpi">
              <span class="pp-kpi-lbl">Buổi vắng</span>
              <strong class="pp-kpi-val">${excused + unexcused}</strong>
              <span class="pp-kpi-sub">Có phép: ${excused} · Không phép: ${unexcused}</span>
            </div>
          </div>

          ${chartCloneHtml}
          ${attendCloneHtml}

          <div class="pp-sheet-section">
            <h4>Chi tiết điểm số &amp; nhận xét từng buổi</h4>
            <div class="tw">
              <table>
                <thead>
                  <tr>
                    <th>Ngày · Lớp</th>
                    <th>Chuyên cần</th>
                    <th>Điểm</th>
                    <th>Bài tập về nhà</th>
                    <th>Nhận xét giáo viên</th>
                  </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
              </table>
            </div>
          </div>

          <div class="pp-sheet-sign">
            <div>
              <strong>Phụ huynh học sinh</strong>
              <span>(Ký và ghi rõ họ tên)</span>
            </div>
            <div>
              <strong>Đại diện EduCenter / Giáo viên</strong>
              <span>Xuất từ hệ thống EduCenter ERP</span>
            </div>
          </div>
        </div>`;

      openDialog(
        `Phiếu học tập · ${currentStudent.hoTen}`,
        sheetHtml,
        null,
        "",
        button("In / Lưu PDF", "print", "", "p"),
      );
    }

    function openPassword() { AccountUI.password(); }

    document.addEventListener("click", async (event) => {
      if (
        !$("parentNotificationPanel").contains(event.target) &&
        !$("parent-bell").contains(event.target)
      )
        showNotifications(false);
      if (!$("parentAccountMenu").contains(event.target))
        $("parentAccountMenu").open = false;
      const control = event.target.closest(
        "button[data-tab], button[data-action], button[data-calendar-view], .np-item[data-action='read']",
      );
      if (!control || control.disabled) return;
      if (control.dataset.tab) {
        location.hash = `/parent/parent-${control.dataset.tab}`;
        showScreen();
        return;
      }
      if (control.dataset.calendarView) {
        calendarView = control.dataset.calendarView;
        renderCalendar();
        return;
      }
      const action = control.dataset.action;
      const id = control.dataset.id;
      if (
        loading &&
        [
          "leave",
          "leave-session",
          "pay",
          "proposal-accept",
          "proposal-reject",
          "read",
          "read-all",
        ].includes(action)
      ) {
        notify("Đang cập nhật dữ liệu. Vui lòng thử lại sau ít giây.");
        return;
      }
      switch (action) {
        case "child":
          selectChild(id);
          break;
        case "reload":
          await loadData();
          break;
        case "previous-week":
          changeCalendarPeriod(-1);
          break;
        case "next-week":
          changeCalendarPeriod(1);
          break;
        case "today":
          calendarDay = dayKey(serverNow);
          renderCalendar();
          ensureCalendarRangeLoaded();
          break;
        case "pick-month":
          event.stopPropagation();
          window.ECPicker?.openMonthMenu(control, calendarDay.slice(0, 7), (ym) => {
            if (!ym) return;
            calendarDay = `${ym}-01`;
            renderCalendar();
            ensureCalendarRangeLoaded();
          });
          break;
        case "session":
          openSession(id);
          break;
        case "leave-session":
          closeDialog();
          openLeave(id);
          break;
        case "leave":
          openLeave();
          break;
        case "export-ics":
          exportParentScheduleIcs();
          break;
        case "print-progress":
          openProgressPrintSheet();
          break;
        case "pay":
          openInvoice(id, true);
          break;
        case "enroll-course":
          openEnrollCourse();
          break;
        case "invoice":
          openInvoice(id);
          break;
        case "proposal-accept":
          respondToProposal(id, true);
          break;
        case "proposal-reject":
          respondToProposal(id, false);
          break;
        case "password":
          openPassword();
          break;
        case "dialog-close":
          closeDialog();
          break;
        case "print":
          window.print();
          break;
        case "copy-text": {
          const val = control.dataset.copy || "";
          if (!val) break;
          try {
            await navigator.clipboard.writeText(val);
            const orig = control.textContent;
            control.textContent = "Đã chép ✓";
            control.classList.add("copied");
            setTimeout(() => {
              if (control.isConnected) {
                control.textContent = orig;
                control.classList.remove("copied");
              }
            }, 1500);
          } catch {
            notify("Mã: " + val);
          }
          break;
        }
        case "read":
          await busy(control, async () => {
            await HttpService.post(
              `/communication/notifications/${Number(id)}/read`,
              {},
            );
            await loadData();
          });
          break;
        case "read-all":
          await busy(control, async () => {
            await HttpService.post("/communication/notifications/read-all", {});
            await loadData();
            notify("Đã đánh dấu tất cả thông báo là đã đọc.");
          });
          break;
      }
    });
    $("studentSelector").addEventListener("change", (event) =>
      selectChild(event.target.value),
    );
    $("btnLogout")?.addEventListener("click", (event) =>
      busy(event.currentTarget, async () => {
        await HttpService.post("/auth/logout", {});
        AccessService.markLoggedOut();
        window.location.replace(AppConfig.AUTH_PAGE + "?loggedOut=1");
      }),
    );
    $("parent-menu").addEventListener("click", () => {
      const open = $("parent-sidebar").classList.toggle("open");
      $("parent-backdrop").hidden = !open;
      $("parent-menu").setAttribute("aria-expanded", String(open));
    });
    $("parent-backdrop").addEventListener("click", closeMenu);
    $("parent-bell").addEventListener("click", () => {
      showNotifications($("parentNotificationPanel").hidden);
      $("parentAccountMenu").open = false;
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !dialog.open) {
        closeMenu();
        showNotifications(false);
        $("parentAccountMenu").open = false;
      }
    });
    dialog.addEventListener("click", (event) => {
      if (event.target === dialog) closeDialog();
    });
    dialog.addEventListener("cancel", (event) => {
      if (dialog.dataset.busy === "true") event.preventDefault();
    });
    window.addEventListener("account-profile-updated", () => loadData());
    window.addEventListener("hashchange", showScreen);
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden) scheduleBillingAutoSync();
      else { clearTimeout(billingAutoTimer); billingAutoTimer = null; }
    });
    showScreen();
    render();
    loadData();
  });
})();

// Màn quản lý phụ huynh dùng trong cổng Giáo vụ.
(() => {
  if (!window.Admin || !window.StaffUI) return;
  function render(rows) {
    StaffUI.rows('parentsTableBody',5,rows.map(row=>`<tr>
      <td><b>${Admin.esc(row.hoTen)}</b><br><small class="code-short">PH-${row.userId}</small></td>
      <td>${Admin.esc(row.sdt || '—')} · ${Admin.esc(row.email)}<br><small>${Admin.esc(row.tenKhuVuc || '—')}${row.diaChi ? ' · ' + Admin.esc(row.diaChi) : ''}</small></td>
      <td><b>${row.soCon}</b> <small>HV</small></td>
      <td>${Admin.tag(row.username || 'Chưa cấp TK',row.accountStatus==='active'?'ok':'w')}</td>
      <td class="act-col">${Admin.button('Chi tiết','parent-detail',row.userId)}</td>
    </tr>`));
    Admin.$('parentsTableBody').querySelectorAll('[data-action]').forEach(button=>button.addEventListener('click',()=>parentDetail(Number(button.dataset.id))));
  }
  StaffUI.register('staff-parents','Hồ sơ Phụ huynh',()=>{
    const q = StaffUI.getSearch('parentsTableBody');
    return Admin.api('/api/people/parents'+(q?'?'+Admin.query({q}):''));
  },rows=>{
    render(rows);
    StaffUI.search('parentsTableBody',async q=>render(await Admin.api('/api/people/parents?'+Admin.query({q}))),{
      placeholder:'Tìm theo mã PH-..., họ tên, SĐT hoặc email…'
    });
    document.querySelector('#staff-parents [data-act="open-parent-form"]').hidden=!StaffUI.can('TiepNhanYeuCau','add');
  });
  Admin.actions({ 'open-parent-form': () => window.openParentFormModal() });
  window.openParentFormModal = async id => {
    try {
      const [catalog,parent]=await Promise.all([Admin.api('/api/administration/catalog'),id?Admin.api('/api/people/parents/'+id):Promise.resolve(null)]);
      const fields=[{name:'hoTen',label:'Họ tên phụ huynh',required:true,maxLength:150},
        {name:'sdt',label:'Số điện thoại',maxLength:20,nullable:true},{name:'email',label:'Email nhận thông báo',type:'email',required:true,maxLength:150},
        StaffUI.select('khuVucId','Khu vực',catalog.regions),{name:'diaChi',label:'Địa chỉ',maxLength:255,nullable:true},
        {name:'ngheNghiep',label:'Nghề nghiệp',maxLength:150,nullable:true}];
      fields.forEach(field=>{if(parent)field.value=parent[field.name];});
      Admin.formDialog({title:parent?'Sửa hồ sơ phụ huynh':'Thêm hồ sơ phụ huynh',fields,onSubmit:async body=>{
        if(body.khuVucId!=null)body.khuVucId=Number(body.khuVucId);
        await Admin.api('/api/people/parents'+(id?'/'+id:''),id?'PUT':'POST',body);
        toast('Đã lưu hồ sơ phụ huynh.','ok');Admin.render();
      }});
    }catch(error){toast(error.message,'err');}
  };
  async function parentDetail(id) {
    try {
      const parent=await Admin.api('/api/people/parents/'+id);
      Admin.dialog('Hồ sơ phụ huynh · '+parent.hoTen,`<div class="dialog-body"><dl class="staff-detail-list"><dt>Họ tên</dt><dd>${Admin.esc(parent.hoTen)}</dd><dt>Liên hệ</dt><dd>${Admin.esc(parent.sdt || '—')} · ${Admin.esc(parent.email)}</dd><dt>Địa chỉ</dt><dd>${Admin.esc(parent.diaChi || '—')}</dd><dt>Tài khoản web</dt><dd>${Admin.esc(parent.username || 'Chờ Admin cấp tài khoản')}</dd></dl><h3>Các con đã liên kết</h3>${Admin.table([{key:'maHv',label:'Mã học viên'},{key:'hoTen',label:'Học viên'},{key:'tenCapLop',label:'Khối lớp'}],parent.hocViens)}
        <div class="btn-group">${StaffUI.can('TiepNhanYeuCau','edit')?'<button class="btn" id="staff-edit-parent">Sửa hồ sơ</button>':''}${StaffUI.can('QuanLyLopHoc','add')?'<button class="btn p" id="staff-add-child">Thêm học viên cho phụ huynh</button>':''}</div></div>`);
      Admin.$('staff-edit-parent')?.addEventListener('click',()=>openParentFormModal(id));
      Admin.$('staff-add-child')?.addEventListener('click',()=>openStudentForm(null,id));
    }catch(error){toast(error.message,'err');}
  }
})();
