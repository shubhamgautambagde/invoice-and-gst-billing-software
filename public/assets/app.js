// Progressive enhancement: line rows, product picker, live preview (server is authoritative).
const tbody=document.querySelector('#items tbody');
function recalc(){
  if(!tbody)return;let taxable=0,tax=0;
  const pos=document.getElementById('pos');
  tbody.querySelectorAll('.itemrow').forEach(row=>{
    const v=n=>parseFloat(row.querySelector(`[name="${n}[]"]`).value)||0;
    const gross=v('qty')*v('price')*(1-v('discount')/100),rate=v('tax_rate')/100;
    const inc=row.querySelector('[name="includes_tax[]"]').value==='1';
    const tx=inc?gross/(1+rate):gross, t=inc?gross-tx:tx*rate;
    taxable+=tx;tax+=t;
    row.querySelector('.linetotal').textContent='₹'+(tx+t).toFixed(2);
  });
  const el=document.getElementById('livecalc');
  if(el)el.textContent=`Preview — Taxable ₹${taxable.toFixed(2)} · GST ₹${tax.toFixed(2)} · Total ₹${(taxable+tax).toFixed(2)} (round-off applied on save; CGST/SGST or IGST by place of supply${pos?' '+pos.value:''})`;
}
if(tbody){
  tbody.addEventListener('input',recalc);tbody.addEventListener('change',recalc);
  tbody.addEventListener('click',e=>{if(e.target.classList.contains('delrow')&&tbody.rows.length>1){e.target.closest('tr').remove();recalc();}});
  document.getElementById('addrow')?.addEventListener('click',()=>{
    const tr=tbody.rows[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(i=>{i.value=i.name==='qty[]'?'1':i.name==='tax_rate[]'?'18':'0';});
    tr.querySelector('[name="description[]"]').value='';tr.querySelector('[name="hsn[]"]').value='';
    tbody.appendChild(tr);recalc();
  });
  const pick=document.getElementById('productpick');
  pick?.addEventListener('change',()=>{
    const o=pick.selectedOptions[0];if(!o||!o.value)return;const row=tbody.rows[0];
    row.querySelector('[name="description[]"]').value=o.dataset.name;
    row.querySelector('[name="hsn[]"]').value=o.dataset.hsn;
    row.querySelector('[name="price[]"]').value=o.dataset.price;
    row.querySelector('[name="tax_rate[]"]').value=o.dataset.tax;
    row.querySelector('[name="includes_tax[]"]').value=o.dataset.inc;recalc();
  });
  const cust=document.getElementById('custpick'),pos=document.getElementById('pos');
  cust?.addEventListener('change',()=>{const s=cust.selectedOptions[0]?.dataset.state;if(s&&pos)pos.value=s;recalc();});
  pos?.addEventListener('change',recalc);recalc();
}
