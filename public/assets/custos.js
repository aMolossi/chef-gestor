(() => {
 'use strict';const form=document.getElementById('cost-form');if(!form)return;
 const nature=form.querySelector('#cost-nature');const purchase=form.querySelector('[data-purchase-fields]');const amount=form.querySelector('[data-expense-amount]');
 function toggle(){const stock=nature.value==='estoque';purchase.hidden=!stock;amount.hidden=stock;amount.querySelector('input').disabled=stock;purchase.querySelectorAll('input,select').forEach(input=>input.disabled=!stock);for(const id of ['cost-stock-item','cost-quantity','cost-unit-price'])form.querySelector('#'+id).required=stock;}
 nature.addEventListener('change',()=>{if(nature.value==='estoque')form.querySelector('#cost-category').value='Compra de estoque';toggle();});
 form.querySelector('#cost-product').addEventListener('change',event=>{if(event.target.value!=='0'){form.querySelector('#cost-stock-item').value=event.target.selectedOptions[0].textContent;form.querySelector('#cost-unit').value='un';}});
 toggle();
})();
