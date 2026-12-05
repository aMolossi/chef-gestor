(() => {
  'use strict';
  const panel=document.querySelector('#notifications');
  if(!panel)return;
  const status=panel.querySelector('#notification-status');
  const links=panel.querySelector('#notification-links');
  const refresh=panel.querySelector('#refresh-queue');
  const seen=new Set(JSON.parse(panel.dataset.pending||'[]'));
  let cursor=Number(panel.dataset.cursor);
  let stopped=false;
  let timer;
  async function poll(){
    try{
      const response=await fetch('index.php?r=novidades&cursor='+cursor,{headers:{Accept:'application/json'},cache:'no-store'});
      if(!response.ok || !response.headers.get('Content-Type')?.includes('application/json'))throw Error('Sessão ou conexão indisponível');
      const data=await response.json();
      const incoming=[...data.eventos.map(item=>item.pedido_id),...data.atuais];
      for(const id of incoming){
        if(seen.has(id))continue;
        seen.add(id);
        const a=document.createElement('a');
        a.className='secondary';
        a.href='index.php?r=pedido&id='+encodeURIComponent(id);
        a.textContent='Novo pedido #'+id;
        links.prepend(a);
      }
      cursor=data.cursor;
      status.textContent=data.pendentes+' pedido(s) aguardando conferência. Atualização automática ativa.';
      refresh.hidden=false;
      const pageResponse=await fetch(location.href,{cache:'no-store'});
      if(pageResponse.ok){
        const documentCopy=new DOMParser().parseFromString(await pageResponse.text(),'text/html');
        for(const selector of ['.order-list','.summary-grid','.panel-heading']){
          const current=document.querySelector(selector), updated=documentCopy.querySelector(selector);
          if(current && updated && !current.contains(document.activeElement) && current.innerHTML!==updated.innerHTML){
            current.replaceChildren(...updated.childNodes);
          }
        }
      }
    }catch(error){
      status.textContent='Atualização interrompida. Tentando reconectar. Seus filtros continuam preenchidos.';
      refresh.hidden=false;
    }finally{
      if(!stopped)timer=setTimeout(poll,5000);
    }
  }
  window.addEventListener('pagehide',()=>{stopped=true;clearTimeout(timer);});
  window.addEventListener('pageshow',event=>{if(event.persisted){stopped=false;poll();}});
  timer=setTimeout(poll,5000);
})();
