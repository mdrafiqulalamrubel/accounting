</div><!-- /main -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
function toggleMenu(btn, menuId) {
    const menu = document.getElementById(menuId);
    if (menu) {
        if (menu.style.display === 'none' || !menu.style.display) {
            menu.style.display = 'block';
            btn.classList.add('open');
        } else {
            menu.style.display = 'none';
            btn.classList.remove('open');
        }
    }
}
</script>

<script>
function showToast(msg,type='success'){const el=document.createElement('div');el.className=`alert alert-${type} alert-dismissible position-fixed shadow`;el.style.cssText='bottom:24px;right:24px;z-index:9999;min-width:280px;max-width:420px';el.innerHTML=msg+`<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;document.body.appendChild(el);setTimeout(()=>el.remove(),4500);}
function copyToClipboard(text){navigator.clipboard.writeText(text).then(()=>showToast('Copied!','success')).catch(()=>showToast('Copy failed','danger'));}
function formatNumber(n,d=2){return new Intl.NumberFormat('en-IN',{minimumFractionDigits:d,maximumFractionDigits:d}).format(n);}
function today(){return new Date().toISOString().slice(0,10);}
function addDays(dateStr,days){const d=new Date(dateStr);d.setDate(d.getDate()+days);return d.toISOString().slice(0,10);}
function printSection(id){const el=document.getElementById(id);if(!el){window.print();return;}const w=window.open('','_blank');w.document.write(`<html><head><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css"><style>body{padding:20px}</style></head><body>${el.innerHTML}</body></html>`);w.document.close();w.print();}
function escHtml(str){const d=document.createElement('div');d.appendChild(document.createTextNode(str||''));return d.innerHTML;}
async function confirmAction(url, data, msg, onSuccess) {
    if (!confirm(msg || 'Are you sure?')) return;
    try {
        const r = await fetch(url, {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: new URLSearchParams(data)});
        const res = await r.json();
        showToast(res.msg || (res.ok ? 'Done.' : 'Error.'), res.ok ? 'success' : 'danger');
        if (res.ok && typeof onSuccess === 'function') onSuccess(res);
    } catch(e) { showToast('Request failed: ' + e.message, 'danger'); }
}
</script>
</body>
</html>
