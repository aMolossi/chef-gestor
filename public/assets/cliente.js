(() => {
 'use strict';
 const form=document.querySelector('[data-customer-form]');if(!form)return;
 const original=JSON.parse(form.dataset.original);
 const fieldsets=[...form.querySelectorAll('[data-customer-fields]')];
 const fields=fieldsets.flatMap(fieldset=>[...fieldset.querySelectorAll('input[name],select[name],textarea[name]')]);
 const edit=document.querySelector('[data-customer-edit]');const actions=form.querySelector('[data-customer-actions]');
 const label=document.getElementById('customer-mode-label');const status=form.querySelector('[data-customer-status]');
 const dialog=document.getElementById('customer-unsaved-dialog');const save=dialog.querySelector('[data-customer-save]');
 const returnField=form.elements.namedItem('cliente_retorno');
 let editing=form.dataset.editing==='true';let submitting=false;let pendingTarget=null;let origin=null;
 const dirty=()=>editing&&fields.some(field=>field.value!==String(original[field.name]??''));
 function updateStatus(){status.textContent=dirty()?'Alterações ainda não salvas.':'';}
 function setEditing(value){
   editing=value;form.dataset.editing=String(value);form.classList.toggle('customer-view',!value);
   fieldsets.forEach(fieldset=>fieldset.disabled=!value);edit.hidden=value;actions.hidden=!value;
   label.textContent=value?'Edição em andamento. Salve os dados ao final.':'Dados protegidos para consulta. Clique em Editar dados para alterar.';
   updateStatus();
 }
 function restore(){fields.forEach(field=>field.value=String(original[field.name]??''));form.elements.namedItem('versao').value=original.versao;returnField.value='';setEditing(false);}
 function requestExit(target=null){
   if(!dirty()){restore();if(target)location.assign(target);else edit.focus();return;}
   pendingTarget=target;origin=document.activeElement;save.textContent=target?'Salvar e sair':'Salvar alterações';dialog.showModal();
 }
 edit.addEventListener('click',()=>{setEditing(true);fields[0]?.focus();});
 form.querySelector('[data-customer-cancel]').addEventListener('click',()=>requestExit());
 fields.forEach(field=>{field.addEventListener('input',updateStatus);field.addEventListener('change',updateStatus);});
 dialog.querySelector('[data-customer-stay]').addEventListener('click',()=>dialog.close());
 dialog.addEventListener('cancel',event=>{event.preventDefault();dialog.close();});
 dialog.addEventListener('close',()=>{pendingTarget=null;origin?.focus();});
 dialog.querySelector('[data-customer-discard]').addEventListener('click',()=>{
   const target=pendingTarget;dialog.close();restore();if(target)location.assign(target);else edit.focus();
 });
 save.addEventListener('click',()=>{
   const target=pendingTarget;dialog.close();returnField.value=target||'';form.requestSubmit();
 });
 form.addEventListener('invalid',()=>{returnField.value='';},true);
 form.addEventListener('submit',event=>{if(!editing){event.preventDefault();return;}submitting=true;});
 document.addEventListener('click',event=>{
   if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||!dirty())return;
   const link=event.target.closest('a[href]');if(!link||link.target==='_blank'||link.hasAttribute('download'))return;
   const target=new URL(link.href,location.href);
   if(target.origin!==location.origin||target.pathname!==location.pathname||(!target.search&&target.hash))return;
   if(target.pathname===location.pathname&&target.search===location.search&&target.hash)return;
   event.preventDefault();requestExit('index.php'+target.search);
 });
 document.addEventListener('keydown',event=>{
   if(event.key!=='Escape'||!editing||document.querySelector('dialog[open]'))return;
   event.preventDefault();requestExit();
 });
 window.addEventListener('beforeunload',event=>{if(dirty()&&!submitting){event.preventDefault();event.returnValue='';}});
 setEditing(editing);
})();
