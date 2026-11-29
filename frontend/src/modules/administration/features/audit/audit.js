'use strict';
(() => {
  const Admin=window.Admin;
  const actions={them:'Thêm mới',sua:'Cập nhật',xoa:'Xóa',dang_nhap:'Đăng nhập',chot_cong:'Chốt công',mo_khoa_cong:'Mở khóa công',duyet:'Phê duyệt',khac:'Khác'};
  let filters={q:'',bang:'',hanhDong:'',tuNgay:'',denNgay:'',page:1,perPage:25};
  let auditController=null;
  let searchTimer=null;

  function renderAuditRows(data){
    const body=Admin.$('auditBody');
    if(!body) return;
    body.innerHTML=data.items.map(row=>`<tr><td class="mono" style="font-size:11px">${Admin.esc(Admin.date(row.createdAt))}</td><td><b>${Admin.esc(row.hoTen||'Hệ thống')}</b></td><td>${Admin.tag(row.bang,'i')}</td><td>${Admin.esc(actions[row.hanhDong]||row.hanhDong)}</td><td><button type="button" class="btn sm" data-act="open-audit-detail" data-id="${row.id}">Xem dữ liệu trước/sau</button></td></tr>`).join('')||Admin.emptyRow(5,'Chưa có dữ liệu phù hợp.');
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
    return {title:'Kiểm toán & Giám sát',html:Admin.view('admin-audit'),bind(){
      const card=document.querySelector('#admin-audit .card');
      card.insertAdjacentHTML('afterbegin',`<form class="admin-filter" id="audit-filter"><label>Tìm kiếm<input name="q" type="search" value="${Admin.esc(filters.q)}" placeholder="Gõ để lọc nhanh…"></label><label>Bảng dữ liệu<input name="bang" value="${Admin.esc(filters.bang)}"></label><label>Thao tác<select name="hanhDong"><option value="">Tất cả</option>${Object.entries(actions).map(([key,label])=>`<option value="${key}" ${key===filters.hanhDong?'selected':''}>${label}</option>`).join('')}</select></label><label>Từ ngày<input name="tuNgay" type="date" value="${Admin.esc(filters.tuNgay)}"></label><label>Đến ngày<input name="denNgay" type="date" value="${Admin.esc(filters.denNgay)}"></label><button class="btn sm">Tra cứu</button></form>`);
      renderAuditRows(data);
      const form=Admin.$('audit-filter');
      const syncFilters=()=>{filters={...filters,...Object.fromEntries(new FormData(form)),page:1};};
      form.addEventListener('submit',event=>{event.preventDefault();clearTimeout(searchTimer);syncFilters();fetchAudit();});
      ['q','bang'].forEach(field=>{
        form.elements[field]?.addEventListener('input',()=>{
          clearTimeout(searchTimer);
          syncFilters();
          searchTimer=setTimeout(fetchAudit,180);
        });
      });
      ['hanhDong','tuNgay','denNgay'].forEach(field=>{
        form.elements[field]?.addEventListener('change',()=>{
          clearTimeout(searchTimer);
          syncFilters();
          fetchAudit();
        });
      });
    }};
  });
  window.openAuditDetail=async id=>{
    try {
      const row=await Admin.api('/api/administration/audit/'+id);
      Admin.dialog('Nhật ký #'+id,`<div class="dialog-body"><p>${Admin.esc(row.hoTen||'Hệ thống')} · ${Admin.esc(Admin.date(row.createdAt))} · ${Admin.esc(row.bang)}</p><h3>Dữ liệu trước</h3><pre class="audit-json">${Admin.esc(JSON.stringify(row.duLieuCu,null,2))}</pre><h3>Dữ liệu sau</h3><pre class="audit-json">${Admin.esc(JSON.stringify(row.duLieuMoi,null,2))}</pre></div>`);
    }catch(error){if(!Admin.isAbortError(error)) toast(error.message,'err');}
  };
  Admin.actions({ 'open-audit-detail': el => window.openAuditDetail(Number(el.dataset.id)) });
})();
