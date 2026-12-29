// 03_FRONTEND/src/assets/js/registro_observaciones.js - Registro de observaciones (pages/registro_observaciones.php). Al filtrar se reemplaza el listado
// (#observationWorkspace) y se vuelve a llamar a sgsVistaObservaciones(), como antes se volvía a correr el script de la página.
// 2026-10-27: salió de la página a este archivo (sistema liviano: el navegador lo guarda).
function sgsVistaObservaciones() {
const observationFilters=document.getElementById('observationFilters');
if(observationFilters){
    let filterTimer;
    const applyObservationFilters=()=>observationFilters.requestSubmit();
    // Cada filtro se aplica apenas cambia (sin botón "Filtrar"); lo escrito espera a que se deje de teclear.
    // Las fechas del calendario (data-obs-fecha) van aparte: se aplican cuando el rango o el mes está completo (más abajo).
    observationFilters.querySelectorAll('input[type="radio"],input[type="date"]:not([data-obs-fecha]),select').forEach(control=>control.addEventListener('change',applyObservationFilters));
    observationFilters.querySelectorAll('input[type="text"],input[type="search"]').forEach(control=>control.addEventListener('input',()=>{
        clearTimeout(filterTimer);
        filterTimer=setTimeout(applyObservationFilters,550);
    }));
    observationFilters.addEventListener('submit',async event=>{
        event.preventDefault();
        const workspace=document.getElementById('observationWorkspace');
        const url=`index.php?${new URLSearchParams(new FormData(observationFilters)).toString()}`;
        const enfocado=document.activeElement&&observationFilters.contains(document.activeElement)?document.activeElement.id:'';
        workspace.classList.add('is-filtering');
        try{
            const response=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}});
            if(!response.ok)throw new Error('No se pudo actualizar el listado');
            const page=new DOMParser().parseFromString(await response.text(),'text/html');
            const nextWorkspace=page.getElementById('observationWorkspace');
            if(!nextWorkspace)throw new Error('Respuesta incompleta');
            workspace.replaceWith(nextWorkspace);
            history.replaceState({},'',url);
            sgsVistaObservaciones();
            // Quien estaba escribiendo sigue en el mismo campo, con el cursor al final.
            const campo=enfocado?document.getElementById(enfocado):null;
            if(campo){campo.focus();if(typeof campo.value==='string'&&campo.type!=='date'&&campo.setSelectionRange){const fin=campo.value.length;try{campo.setSelectionRange(fin,fin)}catch(e){}}}
        }catch(error){
            workspace.classList.remove('is-filtering');
            window.showToast('No se pudieron aplicar los filtros. Inténtelo nuevamente.', 'error');
        }
    });
}
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

// Escuchas por delegación sobre todo el documento: una sola vez, aunque esta función se vuelva a correr tras cada filtrado
// (2026-12-29: antes se sumaban una por filtrado y las fechas se aplicaban varias veces).
if (!sgsVistaObservaciones.delegado) {
    sgsVistaObservaciones.delegado = true;
    // 2026-12-08 (pedido del usuario): un solo filtro de fechas con calendario: rango (desde–hasta) o un mes completo. Va por
    // delegación porque el listado (con el formulario) se reemplaza al filtrar.
    document.addEventListener('click', event => {
        const modo = event.target.closest('[data-obs-fechas-modo]');
        if (modo) {
            const panel = modo.closest('.obs-fechas-panel');
            panel.querySelectorAll('[data-obs-fechas-modo]').forEach(b => b.classList.toggle('active', b === modo));
            panel.querySelectorAll('[data-obs-fechas-panel]').forEach(p => p.classList.toggle('d-none', p.dataset.obsFechasPanel !== modo.dataset.obsFechasModo));
            return;
        }
        const quitar = event.target.closest('[data-obs-fechas-quitar]');
        if (quitar) ponerFechas(quitar.closest('form'), ['', ''], true);
    });
    // 2026-12-29 (pedido del usuario: los filtros no dependen de un botón): las fechas se aplican solas, sin «Aplicar». El mes, al
    // elegirlo; el rango, cuando están las dos fechas (si solo pusiste una, al cerrar el calendario).
    const fechasElegidas = (panel, alCerrar) => {
        const completa = (v) => v >= '2000'; // mientras se teclea el año, el navegador ya da fechas como 0002-…
        if (panel.querySelector('[data-obs-fechas-modo="mes"]').classList.contains('active')) {
            const mes = panel.querySelector('#obsFechaMes').value;
            if (!mes || !completa(mes)) return null;
            const [anio, numero] = mes.split('-').map(Number);
            return [`${mes}-01`, `${mes}-${String(new Date(anio, numero, 0).getDate()).padStart(2, '0')}`];
        }
        const desde = panel.querySelector('#obsFechaDesde').value, hasta = panel.querySelector('#obsFechaHasta').value;
        if ((desde && !completa(desde)) || (hasta && !completa(hasta)) || (!alCerrar && !(desde && hasta))) return null;
        if (desde && hasta && desde > hasta) { window.showToast('La fecha «Desde» no puede ser posterior a «Hasta».', 'error'); return null; }
        return [desde, hasta];
    };
    const ponerFechas = (form, [desde, hasta], cerrar) => {
        if (form.elements.fecha_desde.value === desde && form.elements.fecha_hasta.value === hasta) return;
        form.elements.fecha_desde.value = desde;
        form.elements.fecha_hasta.value = hasta;
        if (cerrar) bootstrap.Dropdown.getInstance(form.querySelector('#obsFechas'))?.hide();
        form.requestSubmit();
    };
    let esperaFechas = 0;
    document.addEventListener('change', event => {
        const campo = event.target.closest?.('[data-obs-fecha]');
        if (!campo) return;
        clearTimeout(esperaFechas);
        esperaFechas = setTimeout(() => {
            const fechas = campo.isConnected && fechasElegidas(campo.closest('.obs-fechas-panel'), false);
            if (fechas) ponerFechas(campo.closest('form'), fechas, true);
        }, 500);
    });
    document.addEventListener('hide.bs.dropdown', event => {
        if (event.target.id !== 'obsFechas') return;
        clearTimeout(esperaFechas);
        const form = event.target.closest('form'), fechas = fechasElegidas(form.querySelector('.obs-fechas-panel'), true);
        if (fechas) ponerFechas(form, fechas, false);
    });

    // Excel de penalidades (2026-12-08): primero se buscan en Phoenix (por n8n, de a 20) el DNI y el cliente de las órdenes que aún
    // no se tienen; lo hallado queda guardado, así la siguiente descarga sale al instante. Si Phoenix falla, el Excel sale igual.
    document.addEventListener('click', async event => {
        const boton = event.target.closest('#obsExcelPenalidades');
        if (!boton || boton.disabled) return;
        const original = boton.innerHTML;
        const base = 'api/observaciones_export.php?formato=penalidades' + (boton.dataset.query ? '&' + boton.dataset.query : '');
        boton.disabled = true;
        try {
            const info = await (await fetch(base + '&faltan=1')).json().catch(() => ({}));
            if (info.status !== 'success') throw new Error(info.message || 'No se pudo preparar el Excel.');
            if (info.phoenix) {
                for (let i = 0; i < info.faltan.length; i += 20) {
                    boton.innerHTML = `<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Buscando en Phoenix ${Math.min(i + 20, info.faltan.length)} de ${info.faltan.length}…`;
                    const datos = new FormData();
                    info.faltan.slice(i, i + 20).forEach(n => datos.append('numeros[]', n));
                    const r = await fetch('api/observaciones_export.php?accion=clientes', { method: 'POST', body: datos, headers: { 'X-CSRF-Token': csrfToken } });
                    if (!r.ok) {
                        const j = await r.json().catch(() => ({}));
                        window.showToast((j.message || 'No se pudo consultar Phoenix') + '. El Excel sale sin DNI ni cliente de esas órdenes.', 'error');
                        break;
                    }
                }
            }
            window.location.href = base;
        } catch (error) {
            window.showToast(error.message, 'error');
        } finally {
            boton.disabled = false;
            boton.innerHTML = original;
        }
    });
}
const obsEscape=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
function openChecklistDetail(row){
    let detail;
    try{detail=JSON.parse(row.dataset.detail||'{}')}catch(error){return}
    const canRespond=row.dataset.canRespond==='1',canReview=row.dataset.canReview==='1';
    const form=document.getElementById('formChecklistResponse');
    form.reset();
    form.dataset.detail=JSON.stringify(detail);
    document.getElementById('checklistSupervisionId').value=detail.supervision_id||'';
    document.getElementById('checklistDetailCrew').textContent=`${detail.codigo||'Sin código'} · Cuadrilla / T1: ${detail.tecnico1||detail.cuadrilla||'Sin cuadrilla'}`;
    document.getElementById('checklistDetailMeta').innerHTML=`
      <!-- 2026-11-30: ficha de consulta (etiqueta arriba, valor abajo): los nombres largos bajan de línea y nada se monta. -->
      <div class="sgs-ficha-datos">
        ${[['Número de orden',detail.orden],['Ticket',detail.ticket],['Código de pedido',detail.pedido],['Código de supervisión',detail.codigo_supervision]].map(([k,v])=>`<div class="sgs-dato"><span class="sgs-dato-etiqueta">${k}</span><span class="sgs-dato-valor">${obsEscape(v||'—')}</span></div>`).join('')}
        <div class="sgs-dato"><span class="sgs-dato-etiqueta">Partner</span><span class="sgs-dato-valor">${obsEscape(detail.partner||'Sin partner')}</span></div>
        <div class="sgs-dato sgs-dato--ancho"><span class="sgs-dato-etiqueta">Técnico T1</span><span class="sgs-dato-valor">${obsEscape(detail.tecnico1||detail.cuadrilla||'Sin asignar')}${detail.tecnico1_dni ? ` (${obsEscape(detail.tecnico1_dni)})` : ''}</span></div>
        ${detail.tecnico2 ? `<div class="sgs-dato sgs-dato--ancho"><span class="sgs-dato-etiqueta">Técnico T2</span><span class="sgs-dato-valor">${obsEscape(detail.tecnico2)}</span></div>` : ''}
        <div class="sgs-dato"><span class="sgs-dato-etiqueta">Ingreso</span><span class="sgs-dato-valor">${obsEscape(detail.fecha)}</span></div>
        <div class="sgs-dato"><span class="sgs-dato-etiqueta">Fecha límite</span><span class="sgs-dato-valor">${obsEscape(detail.plazo||'No aplica')}</span></div>
        <div class="sgs-dato"><span class="sgs-dato-etiqueta">Estado</span><span class="sgs-dato-valor">${obsEscape(detail.estado)}</span></div>
        <div class="sgs-dato"><span class="sgs-dato-etiqueta">Supervisor</span><span class="sgs-dato-valor">${obsEscape(detail.supervisor||'Sin asignar')}</span></div>
        <div class="sgs-dato sgs-dato--ancho"><span class="sgs-dato-etiqueta">Ubicación</span><span class="sgs-dato-valor">${obsEscape(detail.ubicacion||'No registrada')}</span></div>
      </div>
      ${detail.anulado ? `
        <div class="alert alert-secondary mt-3 mb-0 d-flex align-items-center gap-2">
          <i class="bi bi-slash-circle-fill text-danger fs-5"></i>
          <div>
            <strong>Observación / Checklist anulado</strong>
            ${detail.anulado_por ? ` por <strong>${obsEscape(detail.anulado_por)}</strong>` : ''}
            ${detail.anulado_en ? ` el ${obsEscape(detail.anulado_en)}` : ''}
            ${detail.anulado_motivo ? `<div class="small mt-1 text-muted">Motivo: ${obsEscape(detail.anulado_motivo)}</div>` : ''}
          </div>
        </div>
      ` : ''}
    `;
    document.getElementById('checklistGeneralOriginal').innerHTML=detail.comentario_general?`<div class="p-3 border rounded bg-light"><strong>Comentario general de la cuadrilla</strong><div>${obsEscape(detail.comentario_general)}</div></div>`:'';
    document.getElementById('checklistDetailItems').innerHTML=(detail.items||[]).map((item,index)=>`<div class="col-lg-6"><div class="card h-100 border shadow-sm"><div class="card-body"><div class="d-flex gap-3 mb-3">${item.foto?`<button type="button" class="btn p-0 border-0 bg-transparent checklist-zoom" data-photo="${obsEscape(item.foto)}" data-title="Evidencia original">${item.foto_cargada?`<small class="sgs-foto-hora">${obsEscape(item.foto_cargada)}</small>`:''}<img src="${obsEscape(item.foto)}" class="checklist-detail-photo" alt="Evidencia"></button>`:''}<div><span class="badge bg-warning text-dark mb-2">Observación ${index+1}</span><h6 class="fw-bold mb-1">${obsEscape(item.titulo)}${item.estado?` <span class="badge bg-danger ms-1">${obsEscape(item.estado==='No'?'No tiene':item.estado)}</span>`:''}</h6><p class="small mb-0">${item.observacion?obsEscape(item.observacion):'<span class="text-muted">Sin detalle registrado.</span>'}</p></div></div>${canRespond?`<div class="border-top pt-3"><label class="form-label fw-bold small">Foto del levantamiento *</label><input class="form-control form-control-sm mb-2" type="file" name="foto_item_${Number(item.id)}" accept="image/jpeg,image/png,image/webp" required><label class="form-label fw-bold small">Comentario del levantamiento *</label><textarea class="form-control form-control-sm" name="comentario_item[${Number(item.id)}]" rows="3" required></textarea></div>`:(item.descargo_foto||item.descargo_comentario?`<div class="border-top pt-3"><strong class="small text-success">Levantamiento presentado</strong>${item.descargo_foto?`<button type="button" class="btn p-0 border-0 bg-transparent checklist-zoom d-block my-2" data-photo="${obsEscape(item.descargo_foto)}" data-title="Foto del levantamiento">${item.descargo_cargada?`<small class="sgs-foto-hora">${obsEscape(item.descargo_cargada)}</small>`:''}<img src="${obsEscape(item.descargo_foto)}" class="checklist-detail-photo"></button>`:''}<p class="small mb-0">${obsEscape(item.descargo_comentario)}</p></div>`:'')}</div></div></div>`).join('');
    document.getElementById('checklistResponseArea').classList.toggle('d-none',!canRespond);
    document.getElementById('checklistSubmitButton').classList.toggle('d-none',!canRespond);
    document.getElementById('checklistReviewArea').classList.toggle('d-none',!canReview);
    document.getElementById('checklistApproveButton').classList.toggle('d-none',!canReview);
    document.getElementById('checklistRejectButton').classList.toggle('d-none',!canReview);
    const chkEliminarBtn = document.getElementById('checklistEliminarButton');
    const chkAnularBtn = document.getElementById('checklistAnularButton');
    const chkRestaurarBtn = document.getElementById('checklistRestaurarButton');
    if (chkEliminarBtn) chkEliminarBtn.classList.toggle('d-none', !detail.puede_eliminar);
    if (chkAnularBtn) chkAnularBtn.classList.toggle('d-none', !detail.puede_anular);
    if (chkRestaurarBtn) chkRestaurarBtn.classList.toggle('d-none', !detail.puede_restaurar);
    document.getElementById('checklistPartnerGeneral').textContent=detail.respuesta_general||'';
    document.getElementById('checklistReviewComment').value=detail.evaluacion||'';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalChecklistDetail')).show();
}
function appendChecklistSupervisor(row){try{const detail=JSON.parse(row.dataset.detail||'{}');const meta=document.getElementById('checklistDetailMeta');if(detail.respondido_por)meta.insertAdjacentHTML('beforeend',`<div class="mt-2"><strong>Respondido por (Partner):</strong> ${obsEscape(detail.respondido_por)}${detail.fecha_respuesta?` · ${obsEscape(detail.fecha_respuesta)}`:''}</div>`)}catch(error){}}
const checklistReopenButton=document.createElement('button');checklistReopenButton.type='button';checklistReopenButton.className='btn btn-warning d-none';checklistReopenButton.innerHTML='<i class="bi bi-unlock me-1"></i>Reabrir observación';document.getElementById('checklistSubmitButton')?.before(checklistReopenButton);
function prepareChecklistActions(row){let detail={};try{detail=JSON.parse(row.dataset.detail||'{}')}catch(error){}document.getElementById('checklistEvaluationResult')?.remove();if(detail.evaluacion){const result=document.createElement('div');result.id='checklistEvaluationResult';result.className=`alert ${detail.estado==='Penalizado'?'alert-danger':'alert-success'} mt-3 mb-0`;result.innerHTML=`<strong class="d-block mb-1">${detail.estado==='Penalizado'?'Motivo de no validación':'Resultado de la validación'}</strong><span>${obsEscape(detail.evaluacion)}</span>`;document.getElementById('checklistGeneralOriginal')?.after(result)}checklistReopenButton.classList.toggle('d-none',row.dataset.canReopen!=='1');const review=document.getElementById('checklistReviewComment'),reject=document.getElementById('checklistRejectButton');if(review){review.value='';review.classList.add('d-none');if(review.previousElementSibling)review.previousElementSibling.textContent='Se validan descargos'}if(reject)reject.dataset.awaitingReason='0';if(row.dataset.canRespond==='1'){(detail.items||[]).forEach(item=>{const textarea=document.querySelector(`[name="comentario_item[${Number(item.id)}]"]`),input=document.querySelector(`[name="foto_item_${Number(item.id)}"]`);if(textarea)textarea.value=item.descargo_comentario||'';if(input&&item.descargo_foto){input.required=false;const preview=document.createElement('button');preview.type='button';preview.className='btn btn-sm btn-outline-secondary checklist-zoom mb-2';preview.dataset.photo=item.descargo_foto;preview.dataset.title='Descargo anterior';preview.innerHTML='<i class="bi bi-image me-1"></i>Ver foto anterior';input.after(preview)}})}}
document.querySelectorAll('.checklist-record-row').forEach(row=>{row.addEventListener('click',event=>{if(!event.target.closest('button,a,input,select,textarea,label,[data-no-row-open]')){openChecklistDetail(row);appendChecklistSupervisor(row);prepareChecklistActions(row)}});row.addEventListener('keydown',event=>{if(event.target===row&&(event.key==='Enter'||event.key===' ')){event.preventDefault();openChecklistDetail(row);appendChecklistSupervisor(row);prepareChecklistActions(row)}})});
document.querySelectorAll('.field-record-row').forEach(row=>{const open=()=>row.querySelector('.btn-descargo,.btn-revision,.btn-detalle-flujo')?.click();row.addEventListener('click',event=>{if(event.target.closest('button,a,input,select,textarea,label'))return;open()});row.addEventListener('keydown',event=>{if(event.target===row&&(event.key==='Enter'||event.key===' ')){event.preventDefault();open()}})});
document.getElementById('checklistDetailItems')?.addEventListener('click',event=>{const button=event.target.closest('.checklist-zoom');if(!button)return;document.getElementById('observationPhotoImage').src=button.dataset.photo;document.getElementById('observationPhotoTitle').textContent=button.dataset.title||'Evidencia';bootstrap.Modal.getOrCreateInstance(document.getElementById('modalObservationPhoto')).show()});
document.getElementById('formChecklistResponse')?.addEventListener('submit',async event=>{event.preventDefault();const submit=document.getElementById('checklistSubmitButton');submit.disabled=true;try{const response=await fetch('api/observaciones.php?action=responder_checklist_partner',{method:'POST',headers:{'X-CSRF-Token':csrfToken},body:new FormData(event.currentTarget)});const result=await response.json();window.showToast(result.message||'Levantamiento procesado.',result.status==='success'?'success':'error');if(result.status==='success')location.reload()}catch(error){window.showToast('No se pudo enviar el levantamiento.','error')}finally{submit.disabled=false}});
const checklistReviewComment=document.getElementById('checklistReviewComment');if(checklistReviewComment){checklistReviewComment.classList.add('d-none');if(checklistReviewComment.previousElementSibling)checklistReviewComment.previousElementSibling.textContent='Se validan descargos'}const validButton=document.getElementById('checklistApproveButton'),invalidButton=document.getElementById('checklistRejectButton');if(validButton)validButton.innerHTML='<i class="bi bi-check-circle me-1"></i>Válido';if(invalidButton)invalidButton.innerHTML='<i class="bi bi-x-circle me-1"></i>No válido';
async function evaluateChecklist(approve){const reject=document.getElementById('checklistRejectButton'),reason=document.getElementById('checklistReviewComment');if(!approve&&reject.dataset.awaitingReason!=='1'){reject.dataset.awaitingReason='1';reason.classList.remove('d-none');reason.previousElementSibling.textContent='¿Por qué no se valida la observación? *';reason.placeholder='Detalle el motivo del rechazo...';reason.focus();return}const comment=approve?'':reason.value.trim();if(!approve&&!comment){window.showToast('Indique por qué no se valida la observación.','warning');reason.focus();return}const buttons=[document.getElementById('checklistApproveButton'),reject];buttons.forEach(button=>button.disabled=true);try{const response=await fetch('api/observaciones.php?action=evaluar_checklist',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify({supervision_id:Number(document.getElementById('checklistSupervisionId').value),aprobar:approve,comentario:comment})});const result=await response.json();window.showToast(result.message||'Evaluación procesada.',result.status==='success'?'success':'error');if(result.status==='success')location.reload()}catch(error){window.showToast('No se pudo guardar la evaluación.','error')}finally{buttons.forEach(button=>button.disabled=false)}}
document.getElementById('checklistApproveButton')?.addEventListener('click',()=>evaluateChecklist(true));document.getElementById('checklistRejectButton')?.addEventListener('click',()=>evaluateChecklist(false));
checklistReopenButton.addEventListener('click',async()=>{checklistReopenButton.disabled=true;try{const response=await fetch('api/observaciones.php?action=reabrir_checklist',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify({supervision_id:Number(document.getElementById('checklistSupervisionId').value)})});const result=await response.json();window.showToast(result.message||'Observación reabierta.',result.status==='success'?'success':'error');if(result.status==='success')location.reload()}catch(error){window.showToast('No se pudo reabrir la observación.','error')}finally{checklistReopenButton.disabled=false}});
document.querySelectorAll('.obs-photo-link').forEach(button => button.addEventListener('click', () => {
    document.getElementById('observationPhotoImage').src = button.dataset.photo;
    document.getElementById('observationPhotoTitle').textContent = button.dataset.title || 'Evidencia';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalObservationPhoto')).show();
}));
// Todas las fotos de esta pantalla se ven en el visor común con zoom (main.js)
const observationPhotoModal=document.getElementById('modalObservationPhoto');
if(observationPhotoModal&&!observationPhotoModal.dataset.visor){observationPhotoModal.dataset.visor='1';observationPhotoModal.addEventListener('show.bs.modal',event=>{event.preventDefault();window.sgsVerFoto(document.getElementById('observationPhotoImage').getAttribute('src'),document.getElementById('observationPhotoTitle').textContent)})}
// Responder (partner): de 1 a 3 fotos (2026-10-19) + un comentario general. Se abre desde la fila o desde "Ver detalle".
function abrirRespuestaPartner(id, codigo, titulo){
    document.getElementById('formDescargo').reset();
    document.getElementById('descargoObsId').value=id;
    document.getElementById('descargoCodigo').textContent=codigo?`Pedido o ticket ${codigo}`:'';
    document.getElementById('descargoTitle').textContent=titulo||'Observación';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDescargo')).show();
}
document.querySelectorAll('.btn-descargo').forEach(button => button.addEventListener('click',()=>abrirRespuestaPartner(button.dataset.id,button.dataset.codigo,button.dataset.title)));
document.getElementById('formDescargo')?.addEventListener('submit',async event=>{
    event.preventDefault();
    if (![1,2,3].some(i => document.getElementById('descargoFoto'+i)?.files?.length)) { window.showToast('Adjunte al menos una foto del levantamiento.','error'); return; }
    const submit=event.submitter; submit.disabled=true;
    try{const response=await fetch('api/observaciones.php?action=responder_partner',{method:'POST',headers:{'X-CSRF-Token':csrfToken},body:new FormData(event.currentTarget)});const result=await response.json();window.showToast(result.message||'Descargo procesado.',result.status==='success'?'success':'error');if(result.status==='success')location.reload();}
    catch(error){window.showToast('No se pudo enviar el descargo.','error');}finally{submit.disabled=false;}
});
document.querySelectorAll('.btn-revision').forEach(button=>button.addEventListener('click',()=>{
    document.getElementById('revisionObsId').value=button.dataset.id; document.getElementById('revisionTitle').textContent=button.dataset.title;
    document.getElementById('revisionRespondidoPor').textContent=`Respondido por (Partner): ${button.dataset.respondidoPor||'No registrado'}`;
    document.getElementById('revisionRespuesta').textContent=button.dataset.respuesta||'—'; document.getElementById('revisionComentario').value='';
    let fotos=[];try{fotos=JSON.parse(button.dataset.fotos||'[]')}catch(e){}
    document.getElementById('revisionFotos').innerHTML=fotos.map((foto,i)=>`<div class="border rounded p-2" style="width:180px"><button type="button" class="btn p-0 border-0 bg-transparent review-photo" data-photo="${String(foto.url||'').replace(/"/g,'&quot;')}"><img src="${String(foto.url||'').replace(/"/g,'&quot;')}" class="w-100 rounded" style="height:115px;object-fit:cover" alt="Foto de descargo ${i+1}"></button>${foto.comentario?`<small class="d-block mt-2">${String(foto.comentario).replace(/[&<>]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]))}</small>`:''}</div>`).join('');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalRevision')).show();
}));
document.getElementById('revisionFotos')?.addEventListener('click',event=>{const button=event.target.closest('.review-photo');if(!button)return;document.getElementById('observationPhotoImage').src=button.dataset.photo;document.getElementById('observationPhotoTitle').textContent='Evidencia del levantamiento';bootstrap.Modal.getOrCreateInstance(document.getElementById('modalObservationPhoto')).show();});
document.querySelectorAll('.revision-submit').forEach(button=>button.addEventListener('click',()=>button.closest('form').dataset.aprobar=button.dataset.aprobar));
document.getElementById('formRevision')?.addEventListener('submit',async event=>{
    event.preventDefault(); const comment=document.getElementById('revisionComentario').value.trim();if(!comment){window.showToast('Ingrese el comentario de la revisión.','warning');document.getElementById('revisionComentario').focus();return;}
    const payload={observacion_id:Number(document.getElementById('revisionObsId').value),aprobar_apelacion:event.currentTarget.dataset.aprobar==='1',sustentacion_evaluacion:comment};
    const response=await fetch('api/observaciones.php?action=evaluar_supervisor',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify(payload)});const result=await response.json();window.showToast(result.message||'Revisión procesada.',result.status==='success'?'success':'error');if(result.status==='success')location.reload();
});
// Detalle de la observación: datos de la orden, hallazgo con fotos y seguimiento (respuesta del partner y evaluación WIN)
let flowActual = null;
const flowEstadoClase = estado => ['Levantamiento validado','Apelación Aprobada','No penalizado'].includes(estado) ? 'bg-success' : (['Levantamiento rechazado','Penalidad Directa','Apelación Rechazada'].includes(estado) ? 'bg-danger' : (estado === 'En revisión' ? 'bg-info text-dark' : 'bg-warning text-dark'));
const flowFotos = (fotos, prefijo) => fotos.length
  ? fotos.map((f, i) => `<button type="button" class="sgs-obs-foto flow-original-photo" data-photo="${obsEscape(f.url)}" data-title="${prefijo} ${i + 1}">${f.cargada ? `<small class="sgs-foto-hora">${obsEscape(f.cargada)}</small>` : ''}<img src="${obsEscape(f.url)}" alt="${prefijo} ${i + 1}" loading="lazy">${f.comment ? `<span>${obsEscape(f.comment)}</span>` : ''}</button>`).join('')
  : '<p class="text-muted small mb-0">Sin fotos.</p>';
document.querySelectorAll('.btn-detalle-flujo').forEach(button => button.addEventListener('click', () => {
  let d = {};
  try { d = JSON.parse(button.dataset.detail || '{}'); } catch (error) { return; }
  flowActual = d;
  document.getElementById('flowCodigoVentana').textContent = d.codigo || '—';
  const vencido = d.estado === 'Pendiente' && d.plazo_iso && new Date(d.plazo_iso) < new Date();
  const bannerAnulado = d.anulado ? `
    <div class="alert alert-secondary mb-3 d-flex align-items-center gap-2">
      <i class="bi bi-slash-circle-fill text-danger fs-5"></i>
      <div>
        <strong>Observación anulada</strong>
        ${d.anulado_por ? ` por <strong>${obsEscape(d.anulado_por)}</strong>` : ''}
        ${d.anulado_en ? ` el ${obsEscape(d.anulado_en)}` : ''}
        ${d.anulado_motivo ? `<div class="small mt-1 text-muted">Motivo: ${obsEscape(d.anulado_motivo)}</div>` : ''}
      </div>
    </div>` : '';
  document.getElementById('flowEstado').innerHTML = bannerAnulado + `<span class="badge ${d.anulado ? 'bg-secondary' : flowEstadoClase(d.estado)}">${obsEscape(d.anulado ? 'Anulada' : (d.estado_label || d.estado))}</span>`
    + (!d.anulado && d.plazo ? `<span class="${vencido ? 'text-danger fw-semibold' : 'text-muted'}"><i class="bi bi-alarm me-1"></i>Plazo para regularizar: <strong>${obsEscape(d.plazo)}</strong></span>` : '');
  const dato = (etiqueta, valor) => `<div><dt>${etiqueta}</dt><dd>${obsEscape(valor || '—')}</dd></div>`;
  document.getElementById('flowDatos').innerHTML = dato('Número de orden', d.orden || '—') + dato('Ticket', d.ticket || '—') + dato('Código de pedido', d.pedido || '—') + dato('Código de supervisión', d.codigo_supervision || '—') + dato('Fecha de ingreso', d.fecha) + dato('Plazo para regularizar', d.anulado ? 'Anulada' : (d.plazo || 'No aplica'))
    + dato('Partner', d.partner) + dato('Técnico T1', d.tecnico1 ? `${d.tecnico1}${d.tecnico1_dni ? ` (${d.tecnico1_dni})` : ''}` : (d.cuadrilla || 'Sin asignar'))
    + (d.tecnico2 ? dato('Técnico T2', d.tecnico2) : '')
    + dato('Departamento', [...new Set([d.departamento, d.zona].filter(Boolean))].join(' · ')) + dato('Supervisor', d.supervisor);
  document.getElementById('flowTitulo').textContent = d.titulo || 'Observación registrada';
  const grav = document.getElementById('flowGravedad');
  grav.textContent = d.gravedad || 'Sin gravedad';
  grav.className = 'badge ' + (d.gravedad === 'Media' ? 'bg-warning text-dark' : (d.gravedad ? 'bg-danger' : 'bg-secondary'));
  document.getElementById('flowObservacion').textContent = d.observacion || 'Sin descripción';
  document.getElementById('flowEvidencias').innerHTML = flowFotos(d.fotos || [], 'Evidencia');
  const paso = (icono, titulo, cuando, cuerpo, hecho) => `<li class="${hecho ? 'is-hecho' : ''}"><i class="bi ${icono}"></i><div><strong>${titulo}</strong>${cuando ? `<small class="text-muted ms-2">${obsEscape(cuando)}</small>` : ''}<div class="mt-1">${cuerpo}</div></div></li>`;
  document.getElementById('flowSeguimiento').innerHTML =
    paso('bi-flag', 'Observación registrada', d.fecha, `Por ${obsEscape(d.supervisor)}`, true)
    + (d.anulado ? paso('bi-slash-circle', 'Observación anulada', d.anulado_en, `Por ${obsEscape(d.anulado_por || 'Supervisor')}${d.anulado_motivo ? `<div class="text-danger mt-1">Motivo: ${obsEscape(d.anulado_motivo)}</div>` : ''}`, true) : '')
    + paso('bi-chat-left-text', 'Respuesta del partner', d.fecha_respuesta,
        d.respuesta || (d.descargos || []).length
          ? `${d.respondido_por ? `<small class="d-block text-muted mb-1">Respondió: ${obsEscape(d.respondido_por)}</small>` : ''}<p class="mb-2">${obsEscape(d.respuesta || 'Sin comentario')}</p><div class="sgs-obs-fotos">${flowFotos(d.descargos || [], 'Levantamiento')}</div>`
          : '<span class="text-muted">Todavía no existe un descargo.</span>', Boolean(d.respuesta))
    + paso('bi-shield-check', 'Evaluación WIN', d.fecha_evaluacion, obsEscape(d.evaluacion || 'Todavía no existe una evaluación.'), Boolean(d.evaluacion));
  const btnEliminar = document.getElementById('flowEliminar');
  const btnAnular = document.getElementById('flowAnular');
  const btnRestaurar = document.getElementById('flowRestaurar');
  const btnAmpliar = document.getElementById('flowAmpliar');
  const btnResponder = document.getElementById('flowResponder');
  const btnReabrir = document.getElementById('flowReabrir');
  const btnQuitarPenalidad = document.getElementById('flowQuitarPenalidad');
  if (btnEliminar) btnEliminar.classList.toggle('d-none', !d.puede_eliminar);
  if (btnAnular) btnAnular.classList.toggle('d-none', !d.puede_anular);
  if (btnRestaurar) btnRestaurar.classList.toggle('d-none', !d.puede_restaurar);
  if (btnAmpliar) btnAmpliar.classList.toggle('d-none', !d.puede_ampliar);
  if (btnResponder) btnResponder.classList.toggle('d-none', !d.puede_responder);
  if (btnReabrir) btnReabrir.classList.toggle('d-none', !d.puede_reabrir);
  if (btnQuitarPenalidad) btnQuitarPenalidad.classList.toggle('d-none', !d.puede_quitar_penalidad);
  document.getElementById('flowAcciones').classList.toggle('d-none', !d.puede_eliminar && !d.puede_anular && !d.puede_restaurar && !d.puede_ampliar && !d.puede_responder && !d.puede_reabrir && !d.puede_quitar_penalidad);
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).show();
}));
document.getElementById('flowResponder')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  abrirRespuestaPartner(flowActual.id, flowActual.codigo, flowActual.titulo);
});
document.getElementById('flowAmpliar')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  document.getElementById('plazoObsId').value = flowActual.id;
  document.getElementById('plazoFecha').value = flowActual.plazo_iso;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPlazo')).show();
});
document.getElementById('flowAnular')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  document.getElementById('anularTipoRegistro').value = 'Hallazgo';
  document.getElementById('anularId').value = flowActual.id;
  document.getElementById('anularObsCodigo').textContent = flowActual.codigo || '';
  document.getElementById('anularObsMotivo').value = '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAnularObs')).show();
});
document.getElementById('flowRestaurar')?.addEventListener('click', async () => {
  if (!flowActual) return;
  if (!confirm(`¿Restaurar la observación de ${flowActual.codigo || ''}?`)) return;
  const btn = document.getElementById('flowRestaurar');
  btn.disabled = true;
  try {
    const response = await fetch('api/observaciones.php?action=restaurar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
      body: JSON.stringify({ tipo_registro: 'Hallazgo', id: flowActual.id })
    });
    const result = await response.json();
    window.showToast(result.message || 'Restaurada.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo restaurar la observación.', 'error'); }
  finally { btn.disabled = false; }
});
document.getElementById('flowEliminar')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  document.getElementById('eliminarTipoRegistro').value = 'Hallazgo';
  document.getElementById('eliminarId').value = flowActual.id;
  document.getElementById('eliminarObsCodigo').textContent = flowActual.codigo || '';
  document.getElementById('eliminarObsMotivo').value = '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEliminarObs')).show();
});
document.getElementById('checklistAnularButton')?.addEventListener('click', () => {
  const form = document.getElementById('formChecklistResponse');
  let detail = {};
  try { detail = JSON.parse(form.dataset.detail || '{}'); } catch(e) {}
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalChecklistDetail')).hide();
  document.getElementById('anularTipoRegistro').value = 'Checklist';
  document.getElementById('anularId').value = detail.supervision_id || '';
  document.getElementById('anularObsCodigo').textContent = detail.codigo || '';
  document.getElementById('anularObsMotivo').value = '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAnularObs')).show();
});
document.getElementById('checklistRestaurarButton')?.addEventListener('click', async () => {
  const form = document.getElementById('formChecklistResponse');
  let detail = {};
  try { detail = JSON.parse(form.dataset.detail || '{}'); } catch(e) {}
  if (!confirm(`¿Restaurar el checklist de ${detail.codigo || ''}?`)) return;
  const btn = document.getElementById('checklistRestaurarButton');
  btn.disabled = true;
  try {
    const response = await fetch('api/observaciones.php?action=restaurar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
      body: JSON.stringify({ tipo_registro: 'Checklist', id: detail.supervision_id })
    });
    const result = await response.json();
    window.showToast(result.message || 'Restaurado.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo restaurar el checklist.', 'error'); }
  finally { btn.disabled = false; }
});
document.getElementById('checklistEliminarButton')?.addEventListener('click', () => {
  const form = document.getElementById('formChecklistResponse');
  let detail = {};
  try { detail = JSON.parse(form.dataset.detail || '{}'); } catch(e) {}
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalChecklistDetail')).hide();
  document.getElementById('eliminarTipoRegistro').value = 'Checklist';
  document.getElementById('eliminarId').value = detail.supervision_id || '';
  document.getElementById('eliminarObsCodigo').textContent = detail.codigo || '';
  document.getElementById('eliminarObsMotivo').value = '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEliminarObs')).show();
});
document.getElementById('formEliminarObs')?.addEventListener('submit', async event => {
  event.preventDefault();
  const id = Number(document.getElementById('eliminarId').value);
  const tipo = document.getElementById('eliminarTipoRegistro').value;
  const motivo = document.getElementById('eliminarObsMotivo').value.trim();
  if (!id) return;
  if (motivo.length < 5) { window.showToast('Escribe un motivo de al menos 5 caracteres.', 'error'); return; }
  const boton = document.getElementById('eliminarObsConfirmar');
  boton.disabled = true;
  try {
    const response = await fetch('api/observaciones.php?action=eliminar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
      body: JSON.stringify({ tipo_registro: tipo, id, motivo })
    });
    const result = await response.json();
    window.showToast(result.message || 'Listo.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo eliminar la observación.', 'error'); }
  finally { boton.disabled = false; }
});
document.getElementById('formAnularObs')?.addEventListener('submit', async event => {
  event.preventDefault();
  const id = Number(document.getElementById('anularId').value);
  const tipo = document.getElementById('anularTipoRegistro').value;
  const motivo = document.getElementById('anularObsMotivo').value.trim();
  if (!id) return;
  if (motivo.length < 5) { window.showToast('Escribe un motivo de al menos 5 caracteres.', 'error'); return; }
  const boton = document.getElementById('anularObsConfirmar');
  boton.disabled = true;
  try {
    const response = await fetch('api/observaciones.php?action=anular', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
      body: JSON.stringify({ tipo_registro: tipo, id, motivo })
    });
    const result = await response.json();
    window.showToast(result.message || 'Listo.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo anular la observación.', 'error'); }
  finally { boton.disabled = false; }
});
document.getElementById('modalFlowDetail')?.addEventListener('click',event=>{const button=event.target.closest('.flow-original-photo');if(!button)return;document.getElementById('observationPhotoImage').src=button.dataset.photo;document.getElementById('observationPhotoTitle').textContent=button.dataset.title||'Evidencia original';bootstrap.Modal.getOrCreateInstance(document.getElementById('modalObservationPhoto')).show();});
document.querySelectorAll('.btn-editar-plazo').forEach(button=>button.addEventListener('click',()=>{document.getElementById('plazoObsId').value=button.dataset.id;document.getElementById('plazoFecha').value=button.dataset.fecha;bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPlazo')).show();}));
// Reabrir y quitar penalización (2026-12-03, pedido del usuario).
const sgsIsoLocal = horas => { const d = new Date(Date.now() + horas * 3600000); d.setSeconds(0, 0); const p = n => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`; };
document.getElementById('flowReabrir')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  document.getElementById('reabrirObsId').value = flowActual.id;
  document.getElementById('reabrirFecha').value = sgsIsoLocal(24);
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalReabrir')).show();
});
document.getElementById('flowQuitarPenalidad')?.addEventListener('click', () => {
  if (!flowActual) return;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlowDetail')).hide();
  document.getElementById('quitarPenalidadObsId').value = flowActual.id;
  document.getElementById('quitarPenalidadMotivo').value = '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuitarPenalidad')).show();
});
document.getElementById('formReabrir')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const response = await fetch('api/observaciones.php?action=reabrir', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken }, body: JSON.stringify({ observacion_id: Number(document.getElementById('reabrirObsId').value), fecha_limite_respuesta: document.getElementById('reabrirFecha').value }) });
    const result = await response.json();
    window.showToast(result.message || 'Procesado.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo reabrir la observación.', 'error'); }
});
document.getElementById('formQuitarPenalidad')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const response = await fetch('api/observaciones.php?action=quitar_penalidad', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken }, body: JSON.stringify({ observacion_id: Number(document.getElementById('quitarPenalidadObsId').value), motivo: document.getElementById('quitarPenalidadMotivo').value }) });
    const result = await response.json();
    window.showToast(result.message || 'Procesado.', result.status === 'success' ? 'success' : 'error');
    if (result.status === 'success') location.reload();
  } catch (error) { window.showToast('No se pudo quitar la penalización.', 'error'); }
});
document.getElementById('formPlazo')?.addEventListener('submit',async event=>{event.preventDefault();try{const response=await fetch('api/observaciones.php?action=actualizar_plazo',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify({observacion_id:Number(document.getElementById('plazoObsId').value),fecha_limite_respuesta:document.getElementById('plazoFecha').value})});const result=await response.json();window.showToast(result.message||'Fecha procesada.',result.status==='success'?'success':'error');if(result.status==='success')location.reload()}catch(error){window.showToast('No se pudo actualizar la fecha de levantamiento.','error')}});
}
sgsVistaObservaciones();
