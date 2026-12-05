'use strict';
const el=(tag,text)=>{const node=document.createElement(tag);if(text!=null)node.textContent=text;return node};
const report=document.querySelector('#report');
const num=new Intl.NumberFormat('id-ID');
function table(title,headers,rows,note=''){
  const section=el('section');section.className='tablebox';section.append(el('h2',title));
  if(note)section.append(el('p',note));
  if(!rows.length){section.append(el('p','Belum ada data pada periode ini.'));report.append(section);return}
  const box=el('div');box.className='scroll';const t=el('table'),head=t.createTHead().insertRow(),body=t.createTBody();
  for(const h of headers){const th=el('th',h);th.scope='col';head.append(th)}
  for(const row of rows){const tr=body.insertRow();for(const v of row)tr.insertCell().textContent=typeof v==='number'?num.format(v):v}
  box.append(t);section.append(box);report.append(section);
}
function showMeta(data,type){
  const money=v=>data.currency?new Intl.NumberFormat('id-ID',{style:'currency',currency:data.currency,maximumFractionDigits:2}).format(v):num.format(v);
  const values=n=>[money(n.spend),n.impressions,n.links,n.lpv,n.impressions?num.format(n.clicks*100/n.impressions)+'%':'—',n.results,n.results?money(n.spend/n.results):'—'];
  const titles=['Spend','Impression','Link clicks','Landing page views','CTR (semua klik)',type,'CPR'];
  const box=el('div');
  box.className='metrics';
  values(data.totals).forEach((value,i)=>{
    const formatted=typeof value==='number'?num.format(value):value;
    const card=el('div');
    card.className='metric';
    const amount=el('b',formatted);
    if(formatted.length>18)amount.className='extra-long';
    else if(formatted.length>12)amount.className='long';
    card.append(el('small',titles[i]),amount);
    box.append(card);
  });
  report.append(box);
  table('Kampanye',['Kampanye',...titles],data.rows.map(r=>[r.name,...values(r)]),'CPR dihitung dari spend dibagi jumlah hasil yang dipilih. Periode mengikuti zona waktu akun iklan.');
}
function showWeb(d){
  const sort=(a,b)=>b.at(-1)-a.at(-1);
  const direct=d.source==='first_party';
  table('Pengunjung per halaman',['Halaman','Pengunjung','Page views'],d.pages.sort(sort),direct?'Satu pengunjung dihitung per browser. Homepage digabung di /. Periode mengikuti WIB.':'Homepage tercatat pada / dan dapat muncul sebagai /index.html atau /homepage.html bila alamat itu dibuka.');
  table('Halaman pertama sesi',['Landing page','Pengunjung','Sesi'],d.landings.sort(sort));
  table('Lanjut ke halaman lain',['Dari','Pengunjung yang lanjut'],d.onward,'Pengunjung unik yang membuka halaman SAF lain dengan halaman asal tercatat sebagai referrer.');
  table('Tujuan berikutnya',['Dari','Ke','Pengunjung'],d.transitions.sort(sort));
  table('UTM sesi',['Source','Medium','Campaign','Term','Content','Pengunjung','Sesi'],d.utm.sort(sort),direct?'UTM diambil saat sesi dimulai. Tanda — berarti parameter kosong. Sesi baru dimulai setelah 30 menit tanpa kunjungan halaman atau saat masuk dari kampanye baru.':'Berdasarkan sesi yang tercatat GA4. (not set) berarti nilai UTM tidak tersedia. Satu orang bisa muncul pada beberapa baris.');
}
async function showFunnel(params, current){
  const data={};
  const parts=[['ads','Meta Ads'],['ig','Instagram'],['site','Situs SAF'],['sales','Pembayaran Mayar'],['members','Membership hari ini']];
  const blocks={};
  for(const [id,title] of [...parts,['roas','ROAS pembayaran']]){
    const section=el('section');section.className='tablebox';
    const body=el('div','Memuat…');section.append(el('h2',title),body);report.append(section);blocks[id]=body;
  }
  const idr=v=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(v);
  function metrics(key,rows,note){
    const grid=el('div');grid.className='metrics';
    for(const [name,value] of rows){
      const card=el('div');card.className='metric';const text=value==null?'—':typeof value==='number'?num.format(value):value;
      const amount=el('b',text);if(text.length>12)amount.className=text.length>18?'extra-long':'long';
      card.append(el('small',name),amount);grid.append(card);
    }
    blocks[key].replaceChildren(grid);if(note)blocks[key].append(el('p',note));
  }
  await Promise.all(parts.map(async ([part])=>{
    try{
      const url=new URLSearchParams(params);url.set('part',part);
      const r=await fetch('report.php?'+url);const d=await r.json();
      if(!current())return;if(!r.ok)throw Error(d.error||'Data belum tersedia.');
      data[part]=d;
      if(part==='ads')metrics(part,[['Impressions',d.impressions],['Link clicks',d.links],['Landing page views',d.lpv],['Add to cart · Meta',d.results],['Spend',d.currency?new Intl.NumberFormat('id-ID',{style:'currency',currency:d.currency}).format(d.spend):'—']]);
      if(part==='ig')metrics(part,[['Followers sekarang',d.followers],['Views selama periode',d.views]]);
      if(part==='site')metrics(part,[['Pengunjung unik',Number(d[0])],['Page views',Number(d[1])],['Klik paket ke Mayar',Number(d[2])]]);
      if(part==='sales'){
        const rows=[];for(const [name,g] of Object.entries(d))rows.push([name+' · pembeli unik',g.buyers],[name+' · pembayaran',g.orders],[name+' · nilai settled',idr(g.credit)],[name+' · pembeli ulang',g.renewals]);
        metrics(part,rows,'Pembeli ulang dihitung sekali per produk jika ada pembayaran dalam periode dan pembayaran lain untuk produk yang sama hingga akhir periode. Hanya produk Mayar yang dipetakan.');
      }
      if(part==='members'){
        const rows=[];for(const [name,g] of Object.entries(d))rows.push([name+' · aktif',g.active],[name+' · tagihan hari ini–H+7',g.due],[name+' · akses habis hari ini–H+7',g.expiring]);
        const imports=Object.entries(d).filter(([,g])=>g.snapshot).map(([name,g])=>name+' · impor '+g.snapshot+' WIB');
        if(rows.length)metrics(part,rows,['Status aktif dan jatuh tempo hari ini. Tanda — berarti data tidak tersedia.',...imports].join(' '));
        else blocks[part].textContent='Petakan produk Membership Mayar atau impor daftar masa akses di Pengaturan.';
      }
    }catch(e){if(current())blocks[part].textContent=e.message}
  }));
  if(!current())return;
  const sales=data.sales&&Object.values(data.sales),ads=data.ads;
  if(!sales||!ads){blocks.roas.textContent='Memerlukan laporan pembayaran Mayar dan spend Meta pada periode yang sama.';return}
  const credit=sales.reduce((s,r)=>s+r.attributed,0),orders=sales.reduce((s,r)=>s+r.tagged,0);
  metrics('roas',[['Nilai settled dari UTM Meta Ads',idr(credit)],['Pembayaran teratribusi',orders],['ROAS terlacak',ads.currency==='IDR'&&ads.spend>0&&orders?num.format(credit/ads.spend)+'×':'—']],
    'Nilai settled produk terpilih dengan utm_source meta/facebook/instagram/fb/ig dan utm_medium cpc/paid/paid_social/paidsocial/paid-social/cpm, dibagi seluruh spend akun iklan. Transaksi tanpa pasangan UTM ini tidak masuk pembilang. Angka sebelum penyesuaian refund; tanggal Mayar mengikuti WIB.');
}

const filters=document.querySelector('#filters');
if(filters){
  let seq=0;
  async function loadReport(){
    const id=++seq;const status=document.querySelector('#status');status.textContent='Mengambil laporan…';report.replaceChildren();
    const params=new URLSearchParams(new FormData(filters));params.set('type',filters.dataset.report);
    if(filters.dataset.report==='funnel'){status.textContent='';await showFunnel(params,()=>id===seq);return}
    const type=filters.querySelector('select')?.selectedOptions[0]?.textContent;
    try{const response=await fetch('report.php?'+params);const data=await response.json();if(id!==seq)return;if(!response.ok)throw Error(data.error||'Laporan gagal dimuat.');status.textContent='';filters.dataset.report==='meta'?showMeta(data,type):showWeb(data)}
    catch(e){if(id===seq)status.textContent=e.message}
  }
  filters.addEventListener('submit',e=>{e.preventDefault();loadReport()});loadReport();
}
const editor=document.querySelector('#edition');
if(editor){
  for(const f of editor.querySelectorAll('input[type=file]')){
    const img=f.closest('.slot').querySelector('img');const initial=img.src;let objectURL;
    f.addEventListener('change',()=>{if(objectURL)URL.revokeObjectURL(objectURL);objectURL=f.files[0]?URL.createObjectURL(f.files[0]):null;img.src=objectURL||initial});
  }
  const dialog=document.querySelector('#previewDialog');
  document.querySelector('#preview').onclick=()=>{
    const b=document.querySelector('#previewBody');b.replaceChildren(el('h2','Edisi '+editor.elements.edition.value),el('p',editor.elements.intro.value));
    for(const slot of editor.querySelectorAll('.slot')){const k=slot.dataset.slot;b.append(el('h2',editor.elements[k+'_title'].value));if(editor.elements[k+'_body'])b.append(el('p',editor.elements[k+'_body'].value));b.append(slot.querySelector('img').cloneNode())}
    dialog.showModal();
  };document.querySelector('#dismiss').onclick=()=>dialog.close();
}
