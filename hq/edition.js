(async function loadEdition(){
  const section=document.getElementById('contoh');
  if(!section || !/^https?:$/.test(location.protocol))return;
  const sample='bumi-fundamental-21-des-2026.webp';
  const original=['ihsg-view.webp',sample,'hrum-teknikal.webp','hrum-broker-flow.webp','hrum-trading-plan.webp'];
  const url=id=>original.includes(id)?id:('hq/asset.php?id='+id);
  try {
    const response=await fetch('hq/feed.php',{cache:'no-store'});
    if(!response.ok || !response.headers.get('content-type')?.includes('application/json'))return;
    const edition=await response.json();
    if(!edition?.panels)return;
    const {panels}=edition;
    const valid=k=>panels[k]?.title && (original.includes(panels[k].image)||/^[a-f0-9]{64}$/.test(panels[k].image));
    if(!['market','technical','flow','plan'].every(valid))return;
    const date=new Intl.DateTimeFormat('id-ID',{dateStyle:'long',timeZone:'UTC'}).format(new Date(edition.edition+'T00:00:00Z'));
    section.querySelector('.section-head p').textContent=edition.intro+' · '+date;
    for(const key of ['market','fundamental','technical','flow','plan']){
      if(!valid(key))continue;
      const panel=document.getElementById('panel-'+key);
      if(!panel)continue;
      const p=panels[key], trigger=panel.querySelector('.report-image');
      panel.querySelector('h3').textContent=p.title;
      if(key!=='flow'||p.body)panel.querySelector('.report-copy blockquote,.report-copy p').textContent=p.body;
      trigger.dataset.preview=p.title+' · '+(p.image===sample?'21 Desember 2026':date);trigger.dataset.src=url(p.image);trigger.setAttribute('aria-label','Perbesar '+p.title);
      const img=trigger.querySelector('img');img.src=url(p.image);img.alt=p.title;
    }
    const flow=section.querySelector('.inline-button');
    if(flow){
      flow.dataset.preview=panels.flow.title+' · '+date;flow.dataset.src=url(panels.flow.image);
      flow.replaceChildren(document.createTextNode('Lihat '+panels.flow.title+' '),flow.querySelector('span'));
    }
    const hero=document.querySelector('.hero-art');if(hero){hero.setAttribute('aria-label','Buka cuplikan edisi '+date);hero.querySelector('.hero-caption').firstChild.textContent='Intip edisi '+date+' '}
  }catch{ /* The static edition remains available when the feed is offline. */ }
})();
