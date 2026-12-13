document.documentElement.dataset.theme=localStorage.getItem('th2')||'light';
function tg(){var d=document.documentElement,t=d.dataset.theme==='dark'?'light':'dark';d.dataset.theme=t;localStorage.setItem('th2',t)}
function eye(i){var n=i.parentNode.querySelector('input');n.type=n.type==='password'?'text':'password'}
/* filter tabel sisi-klien (tanpa submit): input/select di baris .fr dengan data-i = indeks kolom */
function tf(t,cnt){const T=document.getElementById(t),fs=[...T.querySelectorAll('.fr input,.fr select')];
 const ap=()=>{let n=0;T.querySelectorAll('tbody tr').forEach(r=>{const ok=fs.every(f=>{const v=f.value.toLowerCase().trim();if(!v)return true;const c=r.children[f.dataset.i];return c&&(c.dataset.v||c.textContent).toLowerCase().includes(v)});r.hidden=!ok;if(ok)n++});if(cnt)document.getElementById(cnt).textContent=n};
 fs.forEach(f=>f.oninput=f.onchange=ap)}
document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('main table').forEach(t=>{t.classList.add('rt');const r0=t.querySelector('tr');if(!r0)return;const hs=[...r0.children].map(x=>x.textContent.trim());if(!r0.closest('thead'))r0.classList.add('hr0');
t.querySelectorAll('tbody tr:not(.hr0)').forEach(r=>[...r.children].forEach((c,i)=>{if(hs[i]&&!c.dataset.label)c.dataset.label=hs[i]}))})});
