'use strict';
document.querySelectorAll('[data-auto-submit]').forEach(input=>input.addEventListener('change',()=>input.form?.requestSubmit()));
const helpText={
 produto:['Produto do cardápio','Escolha o produto e clique em Carregar produto. A simulação usa o custo e a margem cadastrados, sem alterar o preço até você aplicar.'],
 custo:['Custo por unidade','Informe quanto custa produzir ou comprar uma unidade. Considere ingredientes, embalagem e outros custos diretos que você apurou. Exemplo: R$ 14,00 por marmita.'],
 margem:['Margem sobre o preço de venda','Informe a parcela da venda que deve sobrar após o custo unitário. Custo de R$ 14,00 com margem de 30% resulta em R$ 20,00. Essa sobra ainda precisa cobrir as despesas do negócio.'],
 fixos:['Custos fixos mensais','Informe despesas fixas do mês, como aluguel e salários. O valor calcula quantas unidades seriam necessárias para cobri-las no cenário. Ele não é somado automaticamente ao preço sugerido.']
};
const help=document.getElementById('help-dialog');
const dialogOrigin=new WeakMap();
document.querySelectorAll('[data-help]').forEach(button=>button.addEventListener('click',()=>{
 const text=helpText[button.dataset.help];if(!text||!help)return;
 help.querySelector('#help-title').textContent=text[0];help.querySelector('#help-text').textContent=text[1];dialogOrigin.set(help,button);help.showModal();
}));
document.querySelectorAll('dialog').forEach(dialog=>{
 dialog.querySelectorAll('[data-close-dialog]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
 dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dialog.close()});
 dialog.addEventListener('close',()=>dialogOrigin.get(dialog)?.focus());
 if(dialog.hasAttribute('data-auto-open'))dialog.showModal();
});
