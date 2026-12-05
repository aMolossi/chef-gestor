(() => {
 'use strict';
 const picker=document.querySelector('[data-cart-picker]');if(!picker)return;
 const form=picker.closest('form');const state=picker.querySelector('#cart-state');
 const products=new Map(JSON.parse(document.getElementById('checkout-data').textContent).products.map(p=>[Number(p.id),p]));
 let cart=[];try{const saved=JSON.parse(state.value);if(Array.isArray(saved))cart=saved.map(i=>({produto_id:Number(i.produto_id),quantidade:Number(i.quantidade),personalizacao:String(i.personalizacao||''),grupo:String(i.grupo||'')}));}catch{                                                                                }
 const money=cents=>new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(cents/100);
 const productName=p=>p.prato_nome?p.prato_nome+' · '+p.tamanho:p.nome;
 const price=i=>Number(products.get(i.produto_id)?.preco_centavos||0)*i.quantidade;
 const subtotal=()=>cart.reduce((sum,i)=>sum+price(i),0);
 const make=(tag,className,text)=>{const el=document.createElement(tag);if(className)el.className=className;if(text!==undefined)el.textContent=text;return el;};
 const cartError=picker.querySelector('#cart-error');
 function remove(index){const item=cart[index];cart=item.grupo&&products.get(item.produto_id)?.categoria==='marmita'?cart.filter(i=>i.grupo!==item.grupo):cart.filter((unused,n)=>n!==index);render();}
 function render(){
   state.value=JSON.stringify(cart);const target=picker.querySelector('#cart-lines');target.replaceChildren();
   const parents=new Set(cart.filter(i=>i.grupo&&products.get(i.produto_id)?.categoria==='marmita').map(i=>i.grupo));
   cart.forEach((item,index)=>{
     const p=products.get(item.produto_id);if(item.grupo&&parents.has(item.grupo)&&p?.categoria==='adicional')return;
     const row=make('div','cart-line');const detail=make('div','cart-item-detail');detail.append(make('strong','',p?productName(p):'Produto indisponível · '+item.produto_id));
     if(item.personalizacao)detail.append(make('small','',item.personalizacao));
     if(item.grupo)cart.filter(i=>i.grupo===item.grupo&&i!==item).forEach(extra=>detail.append(make('small','cart-extra',extra.quantidade+' × '+(products.get(extra.produto_id)?.nome||'Adicional')+' · '+money(price(extra)))));
     const quantity=make('input','cart-quantity');quantity.type='number';quantity.min='1';quantity.max='500';quantity.value=item.quantidade;quantity.setAttribute('aria-label','Quantidade de '+(p?productName(p):'item'));
     quantity.addEventListener('change',()=>{const value=Number(quantity.value);if(!Number.isInteger(value)||value<1||value>500){quantity.value=item.quantidade;quantity.reportValidity();return;}
       const old=item.quantidade;item.quantidade=value;if(item.grupo&&p?.categoria==='marmita')cart.filter(i=>i.grupo===item.grupo&&i!==item).forEach(i=>i.quantidade=Math.max(1,Math.round(i.quantidade/old*value)));render();});
     let lineTotal=price(item);if(item.grupo&&p?.categoria==='marmita')lineTotal+=cart.filter(i=>i.grupo===item.grupo&&i!==item).reduce((sum,i)=>sum+price(i),0);
     const del=make('button','remove-item','×');del.type='button';del.setAttribute('aria-label','Remover '+(p?productName(p):'item'));del.addEventListener('click',()=>remove(index));
     row.append(detail,quantity,make('strong','cart-line-total',money(lineTotal)),del);target.append(row);
   });
   picker.querySelector('#cart-empty').hidden=cart.length>0;picker.querySelector('#cart-count').textContent=cart.length+' linha'+(cart.length===1?'':'s');picker.querySelector('#cart-subtotal').textContent=money(subtotal());cartError.textContent='';
   form.dispatchEvent(new CustomEvent('cartchange'));
 }
 function push(items){if(cart.length+items.length>50){cartError.textContent='O pedido aceita até 50 linhas. Reduza a seleção.';return false;}cart.push(...items);render();return true;}
 picker.querySelectorAll('[data-add-meal]').forEach(button=>button.addEventListener('click',()=>{
   const card=button.closest('[data-dish]');const size=card.querySelector('[data-size]');const qty=card.querySelector('[data-quantity]');const error=card.querySelector('.picker-error');error.textContent='';
   if(!size.value){size.setAttribute('aria-invalid','true');error.textContent='Escolha o tamanho para adicionar.';size.focus();return;}
   size.removeAttribute('aria-invalid');const quantity=Number(qty.value);if(!Number.isInteger(quantity)||quantity<1||quantity>500){error.textContent='A quantidade mínima é 1 e a máxima é 500.';qty.focus();return;}
   const group=crypto.randomUUID?crypto.randomUUID():Date.now().toString(36)+'-'+Math.random().toString(36).slice(2);
   const items=[{produto_id:Number(size.value),quantidade:quantity,personalizacao:card.querySelector('[data-note]').value.trim(),grupo:group}];
   card.querySelectorAll('[data-addon]:checked').forEach(input=>items.push({produto_id:Number(input.dataset.addon),quantidade:quantity,personalizacao:'',grupo:group}));
   if(push(items)){button.textContent='Adicionado ✓';setTimeout(()=>button.textContent='Adicionar prato',1000);}
 }));
 const openDrinks=picker.querySelector('#open-drinks');const drinkControls=picker.querySelector('#drink-controls');
 openDrinks.addEventListener('click',()=>{drinkControls.hidden=!drinkControls.hidden;openDrinks.setAttribute('aria-expanded',String(!drinkControls.hidden));if(!drinkControls.hidden)picker.querySelector('#drink-product').focus();});
 picker.querySelector('#add-drink').addEventListener('click',()=>{const select=picker.querySelector('#drink-product');const qty=picker.querySelector('#drink-qty');const quantity=Number(qty.value);
   if(!select.value){cartError.textContent='Escolha a bebida ou item.';select.focus();return;}if(!Number.isInteger(quantity)||quantity<1||quantity>500){cartError.textContent='Informe quantidade de 1 a 500.';qty.focus();return;}
   const id=Number(select.value);const previous=cart.find(i=>i.produto_id===id&&!i.grupo&&!i.personalizacao);
   if(previous){if(previous.quantidade+quantity>500){cartError.textContent='O limite por item é de 500 unidades.';return;}previous.quantidade+=quantity;render();}else push([{produto_id:id,quantidade:quantity,personalizacao:'',grupo:''}]);
   select.value='';qty.value='1';
 });
 window.ChefCart={items:()=>cart.map(i=>({...i})),subtotal,summary:()=>cart.map(i=>i.quantidade+' × '+(products.get(i.produto_id)?productName(products.get(i.produto_id)):'Item indisponível')+' · '+money(price(i))+(i.personalizacao?' · Alteração: '+i.personalizacao:''))};
 render();
 if(!form.hasAttribute('data-checkout-form')){form.addEventListener('submit',event=>{if(!cart.length){event.preventDefault();cartError.textContent='Adicione pelo menos um item.';}});return;}
 const mode=document.getElementById('cliente-modo');const customerId=document.getElementById('cliente-id');const search=document.getElementById('cliente-busca');const results=document.getElementById('customer-results');const registration=document.getElementById('new-customer-fields');const customers=JSON.parse(document.getElementById('customer-data').textContent);
 const dialog=document.getElementById('quick-customer-dialog');let pendingSubmit=false;let walkinConfirmed=false;
 const normalize=text=>String(text||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9\s]/g,'');
 function switchCustomer(){document.getElementById('customer-search-box').hidden=mode.value!=='buscar';registration.hidden=mode.value!=='novo';registration.querySelectorAll('input').forEach(input=>input.disabled=mode.value!=='novo');if(mode.value!=='buscar')customerId.value='';}
 function quick(){document.getElementById('quick-name').value=document.getElementById('novo-cliente').value;document.getElementById('quick-phone').value=document.getElementById('telefone').value;document.getElementById('quick-address').value=document.getElementById('cliente-endereco').value;document.getElementById('quick-customer-error').textContent='';dialog.showModal();document.getElementById('quick-name').focus();}
 mode.addEventListener('change',()=>{switchCustomer();walkinConfirmed=false;if(mode.value==='avulso')quick();});
 function choose(customer){customerId.value=customer.id;search.value=customer.nome;results.hidden=true;search.setAttribute('aria-expanded','false');document.getElementById('customer-selected').textContent=customer.nome+' · '+(customer.telefone||'Telefone não informado')+' · '+(customer.bairro||'Bairro não informado');
   document.getElementById('endereco').value=customer.endereco||'';document.getElementById('bairro').value=customer.bairro||'';totals();}
 search.addEventListener('input',()=>{customerId.value='';document.getElementById('customer-selected').textContent='';let term=normalize(search.value).trim();if(/^[0-9\s]+$/.test(term))term=term.replace(/\s/g,'');results.replaceChildren();if(!term){results.hidden=true;search.setAttribute('aria-expanded','false');return;}
   const matches=customers.filter(c=>normalize([c.nome,c.telefone,c.documento,c.cep].join(' ')).includes(term)).slice(0,12);
   matches.forEach(c=>{const button=make('button','customer-option');button.type='button';button.setAttribute('role','option');button.append(make('strong','',c.nome),make('small','',[c.telefone,c.bairro,c.cep].filter(Boolean).join(' · ')));button.addEventListener('click',()=>choose(c));results.append(button);});
   if(!matches.length)results.append(make('p','subtle','Nenhum cliente encontrado. Use Cadastrar novo cliente.'));results.hidden=false;search.setAttribute('aria-expanded','true');
 });
 search.addEventListener('keydown',event=>{if(event.key==='Escape'){results.hidden=true;search.setAttribute('aria-expanded','false');}if((event.key==='ArrowDown'||event.key==='Enter')&&!results.hidden){event.preventDefault();if(event.key==='Enter')results.querySelector('button')?.click();else results.querySelector('button')?.focus();}});
 results.addEventListener('keydown',event=>{if(event.key==='ArrowDown'){event.preventDefault();event.target.nextElementSibling?.focus();}if(event.key==='ArrowUp'){event.preventDefault();(event.target.previousElementSibling||search).focus();}});
 document.addEventListener('click',event=>{if(!document.getElementById('customer-search-box').contains(event.target)){results.hidden=true;search.setAttribute('aria-expanded','false');}});
 document.getElementById('use-quick-customer').addEventListener('click',()=>{const name=document.getElementById('quick-name').value.trim();if(!name){document.getElementById('quick-customer-error').textContent='Informe o nome ou continue sem cadastro.';return;}
   document.getElementById('novo-cliente').value=name;document.getElementById('telefone').value=document.getElementById('quick-phone').value.trim();document.getElementById('cliente-endereco').value=document.getElementById('quick-address').value.trim();document.getElementById('endereco').value=document.getElementById('quick-address').value.trim();mode.value='novo';switchCustomer();dialog.close();
 });
 dialog.addEventListener('close',()=>{walkinConfirmed=true;if(pendingSubmit){pendingSubmit=false;form.requestSubmit();}});
 const delivery=document.getElementById('atendimento');const area=document.getElementById('bairro');const charge=document.getElementById('charge-delivery');const discount=document.getElementById('discount-value');const reason=document.getElementById('discount-reason');
 const discountCents=()=>{
   let value=discount.value.trim();if(value==='')return 0;
   if(/^[1-9][0-9]{0,2}(?:\.[0-9]{3})+(?:,[0-9]{1,2})?$/.test(value))value=value.replace(/\./g,'');
   const parts=value.match(/^([0-9]{1,7})(?:[,.]([0-9]{1,2}))?$/);
   return parts?Number(parts[1])*100+Number((parts[2]||'').padEnd(2,'0')):NaN;
 };
 function totals(){const isDelivery=delivery.value==='entrega';document.getElementById('delivery-fields').hidden=!isDelivery;const fee=Number(area.selectedOptions[0]?.dataset.fee??-1);const value=discountCents();
   document.getElementById('delivery-hint').textContent=fee<0?'Confira a rota; entregas acima de 16 km não são atendidas.':'Taxa sugerida para o bairro: '+money(fee)+'. Você escolhe se cobra.';
   document.getElementById('discount-reason-box').hidden=!(value>0);document.getElementById('discount-custom-box').hidden=!(value>0&&reason.value==='novo');document.getElementById('checkout-total').textContent=money(subtotal()+(isDelivery&&charge.checked?Math.max(0,fee):0)-(Number.isFinite(value)?value:0));
 }
 [delivery,area,charge,reason].forEach(input=>input.addEventListener('change',totals));discount.addEventListener('input',totals);form.addEventListener('cartchange',totals);
 document.getElementById('cliente-endereco').addEventListener('change',event=>{document.getElementById('endereco').value=event.target.value;});
 form.addEventListener('submit',event=>{const error=document.getElementById('checkout-error');error.textContent='';if(!cart.length){event.preventDefault();cartError.textContent='Adicione pelo menos um item.';return;}
   const value=discountCents();if(!Number.isFinite(value)||value<0){event.preventDefault();error.textContent='Confira o valor do desconto.';discount.focus();return;}
   if(value>0&&(!reason.value||(reason.value==='novo'&&!document.getElementById('discount-custom').value.trim()))){event.preventDefault();error.textContent='Informe o motivo do desconto.';reason.focus();return;}
   if(mode.value==='novo'&&!document.getElementById('novo-cliente').value.trim()){event.preventDefault();error.textContent='Informe o nome ou selecione Venda sem cadastro.';return;}
   if(delivery.value==='entrega'&&(!area.value||!document.getElementById('endereco').value.trim())){event.preventDefault();error.textContent='Informe o bairro e o endereço da entrega.';return;}
   if(document.getElementById('confirmado')&&!document.getElementById('confirmado').checked){event.preventDefault();error.textContent='Confirme a proposta revisada com o cliente.';return;}
   if(!customerId.value&&mode.value!=='novo'&&!walkinConfirmed){event.preventDefault();pendingSubmit=true;quick();}
 });
 switchCustomer();if(customerId.value){const selected=customers.find(c=>String(c.id)===customerId.value);if(selected){search.value=selected.nome;document.getElementById('customer-selected').textContent=selected.nome+' · '+(selected.telefone||'');}}totals();
})();
