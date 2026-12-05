(() => {
  'use strict';
  const form=document.querySelector('#simulator-form');
  if(!form) return;
  const steps=[...form.querySelectorAll('[data-step]')];
  const next=form.querySelector('#simulation-next');
  const back=form.querySelector('#simulation-back');
  const submit=form.querySelector('#simulation-submit');
  const error=form.querySelector('#simulation-error');
  const money=value=>new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(value/100);
  let current=0;
  function render(){
    steps.forEach((step,index)=>{step.hidden=index!==current;});
    back.hidden=current===0;
    next.hidden=current===steps.length-1;
    submit.hidden=current!==steps.length-1;
    form.querySelector('#simulation-progress').textContent='Etapa '+(current+1)+' de '+steps.length;
    error.textContent='';
  }
  function summary(){
    const target=form.querySelector('#simulation-summary');
    target.replaceChildren();
    const subtotal=window.ChefCart?.subtotal()??0;
    for(const text of window.ChefCart?.summary()??[]){const p=document.createElement('p');p.textContent=text;target.append(p);}
    const type=form.elements.atendimento.value;
    const option=form.elements.bairro.selectedOptions[0];
    const fee=type==='retirada'?0:Number(option?.dataset.fee??-1);
    for(const text of [
      'Cliente: '+form.elements.nome.value,
      type==='retirada'?'Retirada no balcão':'Entrega: '+form.elements.bairro.value+' · '+form.elements.endereco.value,
      'Pagamento previsto: '+form.elements.pagamento.value,
      'Subtotal: '+money(subtotal),
      fee<0?'Entrega aguardando conferência de rota':'Entrega: '+money(fee),
      fee<0?'Total de itens: '+money(subtotal):'Total: '+money(subtotal+fee)
    ]){
      const p=document.createElement('p');p.textContent=text;target.append(p);
    }
  }
  next.addEventListener('click',()=>{
    for(const input of steps[current].querySelectorAll('input,select')){
      if(input.closest('[data-cart-controls]'))continue;
      if(!input.reportValidity())return;
    }
    if(current===0 && !window.ChefCart?.items().length){
      error.textContent='Escolha pelo menos um item.';return;
    }
    current++;summary();render();steps[current].querySelector('input,select')?.focus();
  });
  back.addEventListener('click',()=>{current--;render();});
  form.addEventListener('submit',event=>{
    if(current!==steps.length-1){event.preventDefault();next.click();}
  });
  render();
})();
