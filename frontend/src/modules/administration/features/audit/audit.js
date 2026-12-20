'use strict';
(() => {
  const Admin=window.Admin;
  const actions={them:'Thêm mới',sua:'Cập nhật',xoa:'Xóa',dang_nhap:'Đăng nhập',chot_cong:'Chốt công',mo_khoa_cong:'Mở khóa công',duyet:'Phê duyệt',khac:'Khác'};
  const tables={
    account:'Tài khoản',users:'Người dùng',role_group_function:'Phân quyền',khoa_hoc:'Khóa học',
    lop_hoc:'Lớp học',lop_hoc_vien:'Xếp lớp',dang_ky_khoa_hoc:'Đăng ký khóa',buoi_hoc:'Lịch học',
    phan_cong_buoi_hoc:'Phân công ca',so_theo_doi_buoi_hoc:'Sổ buổi học',hoa_don:'Hóa đơn',
    thanh_toan:'Phiếu thu',giao_dich_truc_tuyen:'Thanh toán QR',bang_cong_thang:'Bảng công',
    dieu_chinh_cong:'Chỉnh công',lich_su_don_gia_gio:'Đơn giá giờ',don_xin_nghi:'Đơn nghỉ',
    yeu_cau_nghi_lop:'Nghỉ cả lớp',yeu_cau_hoc:'Tuyển sinh',de_xuat_nhan_su:'Ghép lớp',
    de_xuat_tuyen_ca:'Tuyển ca',thong_bao:'Email / Thông báo',cau_hinh:'Cấu hình',
    mon_hoc:'Môn học',co_so:'Cơ sở',phong_hoc:'Phòng học',hoc_vien:'Học viên',nhan_su_chuyen_mon:'Nhân sự'
  };
  let filters={q:'',bang:'',hanhDong:'',tuNgay:'',denNgay:'',page:1,perPage:25};
  let auditController=null;
  let searchTimer=null;

  function renderAuditRows(data){
    const body=Admin.$('auditBody');
    if(!body) return;
    body.innerHTML=data.items.map(row=>`<tr><td class="mono" style="font-size:11.5px">${Admin.esc(Admin.date(row.createdAt))}</td><td><b>${Admin.esc(row.hoTen||'Hệ thống')}</b></td><td>${Admin.tag(tables[row.bang]||row.bang,'i')}</td><td>${Admin.esc(actions[row.hanhDong]||row.hanhDong)}</td><td class="act-col"><button type="button" class="btn sm" data-act="open-audit-detail" data-id="${row.id}">Chi tiết</button></td></tr>`).join('')||Admin.emptyRow(5,'Chưa có dữ liệu phù hợp.');
    const card=document.querySelector('#admin-audit .card');
    card?.querySelector('.admin-pager')?.remove();
    card?.insertAdjacentHTML('beforeend',Admin.pager(data));
    Admin.bindPager(page=>{filters.page=page;fetchAudit();});
  }

  async function fetchAudit(){
    auditController?.abort();
    auditController=new AbortController();
    const signal=auditController.signal;
    try {
      const data=await Admin.api('/api/administration/audit?'+Admin.query(filters),'GET',undefined,{ signal });
      if(signal.aborted) return;
      renderAuditRows(data);
    } catch(error) {
      if(Admin.isAbortError(error)) return;
      toast(error.message,'err');
    }
  }

  Admin.register('admin-audit',async()=>{
    auditController?.abort();
    auditController=null;
    clearTimeout(searchTimer);
    const data=await Admin.api('/api/administration/audit?'+Admin.query(filters));
    return {title:'Nhật ký Kiểm toán',html:Admin.view('admin-audit'),bind(){
      const card=document.querySelector('#admin-audit .card');
      card.insertAdjacentHTML('afterbegin',`<form class="admin-filter" id="audit-filter"><label>Tìm kiếm<input name="q" type="search" value="${Admin.esc(filters.q)}" placeholder="Người thực hiện, nội dung…"></label><label>Phân hệ<select name="bang"><option value="">Tất cả phân hệ</option>${Object.entries(tables).map(([key,label])=>`<option value="${key}" ${key===filters.bang?'selected':''}>${label}</option>`).join('')}</select></label><label>Thao tác<select name="hanhDong"><option value="">Tất cả</option>${Object.entries(actions).map(([key,label])=>`<option value="${key}" ${key===filters.hanhDong?'selected':''}>${label}</option>`).join('')}</select></label><label>Từ ngày<input name="tuNgay" type="date" value="${Admin.esc(filters.tuNgay)}"></label><label>Đến ngày<input name="denNgay" type="date" value="${Admin.esc(filters.denNgay)}"></label></form>`);
      renderAuditRows(data);
      const form=Admin.$('audit-filter');
      const syncFilters=()=>{filters={...filters,...Object.fromEntries(new FormData(form)),page:1};};
      form.addEventListener('submit',event=>{event.preventDefault();clearTimeout(searchTimer);syncFilters();fetchAudit();});
      form.elements.q?.addEventListener('input',()=>{
        clearTimeout(searchTimer);
        syncFilters();
        searchTimer=setTimeout(fetchAudit,180);
      });
      ['bang','hanhDong','tuNgay','denNgay'].forEach(field=>{
        form.elements[field]?.addEventListener('change',()=>{
          clearTimeout(searchTimer);
          syncFilters();
          fetchAudit();
        });
      });
    }};
  });
  function renderAuditDiff(oldVal, newVal) {
    const a = (oldVal && typeof oldVal === 'object' && !Array.isArray(oldVal)) ? oldVal : {};
    const b = (newVal && typeof newVal === 'object' && !Array.isArray(newVal)) ? newVal : {};
    const keys = [...new Set([...Object.keys(a), ...Object.keys(b)])].slice(0, 20);
    if (!keys.length) return '';
    const fmt = v => (v === null || v === undefined || v === '') ? '—' : (typeof v === 'object' ? JSON.stringify(v) : String(v));
    const rows = keys.map(k => ({ field: k, before: fmt(a[k]), after: fmt(b[k]) }));
    return Admin.table([{ key:'field', label:'Trường' }, { key:'before', label:'Trước' }, { key:'after', label:'Sau' }], rows);
  }
  window.openAuditDetail=async id=>{
    try {
      const row=await Admin.api('/api/administration/audit/'+id);
      Admin.dialog('Nhật ký #'+id,`<div class="dialog-body"><p style="margin-top:0"><b>${Admin.esc(row.hoTen||'Hệ thống')}</b> · ${Admin.esc(actions[row.hanhDong]||row.hanhDong)} · ${Admin.tag(tables[row.bang]||row.bang,'i')} · <span style="color:var(--g500)">${Admin.esc(Admin.date(row.createdAt))}</span></p>${renderAuditDiff(row.duLieuCu, row.duLieuMoi)}<details class="rpt-how" style="margin-top:12px"><summary>Xem dữ liệu kỹ thuật (JSON)</summary><h4 style="margin:8px 0 4px">Trước</h4><pre class="audit-json">${Admin.esc(JSON.stringify(row.duLieuCu,null,2))}</pre><h4 style="margin:8px 0 4px">Sau</h4><pre class="audit-json">${Admin.esc(JSON.stringify(row.duLieuMoi,null,2))}</pre></details></div>`);
    }catch(error){if(!Admin.isAbortError(error)) toast(error.message,'err');}
  };
  Admin.actions({ 'open-audit-detail': el => window.openAuditDetail(Number(el.dataset.id)) });
})();
