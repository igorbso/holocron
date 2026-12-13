/* Holocron – client-side app */
(function () {
  'use strict';
  const H = window.HOLOCRON || {};
  const $ = (s, r) => (r || document).querySelector(s);
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
  const DOW = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
  let SUBS = [];
  const charts = {};

  async function api(action, data, method) {
    method = method || (data === undefined ? 'GET' : 'POST');
    const opt = { method, headers: { 'X-CSRF-Token': H.csrf } };
    let url = '/api.php?action=' + action;
    if (method === 'GET') {
      if (data) url += '&' + new URLSearchParams(data).toString();
    } else if (data instanceof FormData) {
      data.append('csrf_token', H.csrf);
      opt.body = data;
    } else {
      opt.headers['Content-Type'] = 'application/json';
      opt.body = JSON.stringify(data || {});
    }
    const r = await fetch(url, opt);
    let j;
    try { j = await r.json(); } catch (e) { j = { ok: false, error: 'Resposta inválida do servidor.' }; }
    if (!j.ok) { alert(j.error || 'Erro inesperado.'); throw new Error(j.error || 'api'); }
    return j;
  }
  const reload = () => location.reload();
  const cssv = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
  window.toggleTheme = () => {
    const t = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    localStorage.setItem('holocron_theme', t); document.documentElement.dataset.theme = t; location.reload();
  };
  const pad = (n) => String(n).padStart(2, '0');
  const ymd = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

  /* ---------- navigation ---------- */
  window.toggleNavGroup = (btn) => btn.closest('.nav-group').classList.toggle('open');
  window.toggleSidebar = () => $('#appShell').classList.toggle('sidebar-collapsed');
  window.toggleMobileMenu = () => $('#sidebar').classList.toggle('mobile-open');

  /* ---------- modal ---------- */
  window.openModal = (title, html) => {
    $('#modalTitle').textContent = title;
    $('#modalBody').innerHTML = html;
    $('#holocronModal').classList.add('open');
    const f = $('#modalBody input:not([type=hidden]):not([type=checkbox]), #modalBody textarea');
    if (f) setTimeout(() => f.focus(), 30);
  };
  window.closeModal = () => $('#holocronModal').classList.remove('open');
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

  const projectOptions = (sel) => '<option value="">— Nenhum —</option>' + (H.projects || []).map((p) => `<option value="${p.id}" ${+sel === +p.id ? 'selected' : ''}>${esc(p.title)}</option>`).join('');
  const subOptions = (pid, sel) => '<option value="">— Nenhum —</option>' + SUBS.filter((s) => !pid || +s.project_id === +pid).map((s) => `<option value="${s.id}" ${+sel === +s.id ? 'selected' : ''}>${esc(s.title)}</option>`).join('');
  async function loadSubs() { try { SUBS = (await api('bootstrap')).subprojects || []; } catch (e) { SUBS = []; } }
  window.refreshSubSelect = () => {
    const p = $('#f_project'), s = $('#f_sub');
    if (p && s) s.innerHTML = subOptions(p.value, '');
  };
  const val = (id) => { const e = document.getElementById(id); return e ? e.value : ''; };
  const chk = (id) => { const e = document.getElementById(id); return e && e.checked ? 1 : 0; };
  const projSubFields = (pid, sid) => `<div class="form-row"><div class="form-group"><label>Projeto</label><select id="f_project" class="form-control" onchange="refreshSubSelect()">${projectOptions(pid)}</select></div><div class="form-group"><label>Subprojeto</label><select id="f_sub" class="form-control">${subOptions(pid, sid)}</select></div></div>`;
  const footer = (fn, label) => `<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;"><button type="button" class="btn" onclick="closeModal()">Cancelar</button><button type="button" class="btn btn-primary" onclick="${fn}">${label || 'Salvar'}</button></div>`;
  const wdChecked = (days, i) => (String(days || '').split(',').includes(String(i + 1)) ? 'checked' : '');
  const recFields = (rec, days) => `<div class="form-row"><div class="form-group"><label>Repetição</label><select id="f_rec" class="form-control">${[['none', 'Não repete'], ['weekly', 'Semanal'], ['monthly', 'Mensal']].map((o) => `<option value="${o[0]}" ${rec === o[0] ? 'selected' : ''}>${o[1]}</option>`).join('')}</select></div><div class="form-group"><label>Dias da semana (semanal) ou do mês (mensal, ex.: 5,20)</label><div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;">${DOW.map((d, i) => `<label style="display:flex;gap:3px;align-items:center;"><input type="checkbox" class="f_wd" value="${i + 1}" ${rec === 'weekly' ? wdChecked(days, i) : ''}>${d}</label>`).join('')}</div></div></div>`;
  window.editText = (title, current, cb, multiline) => {
    window._textCb = cb;
    openModal(title, `<div class="form-group">${multiline ? `<textarea id="f_txt" class="form-control" rows="5">${esc(current)}</textarea>` : `<input id="f_txt" class="form-control" value="${esc(current)}">`}</div>${footer('(async()=>{await window._textCb(document.getElementById(\'f_txt\').value);})()')}`);
  };
  const recDays = () => [...document.querySelectorAll('.f_wd:checked')].map((c) => c.value).join(',');

  /* ---------- quick create / day item ---------- */
  window.openQuickCreateModal = () => openModal('Novo item', `<div style="display:grid;gap:8px;">
    <button class="btn" onclick="openDayItemModal(window.selectedMiniDate||HOLOCRON.today,'event')">📌 Evento / bloco de agenda</button>
    <button class="btn" onclick="openTaskModal()">✅ Tarefa</button>
    <button class="btn" onclick="openProjectModal()">📁 Projeto</button>
    <button class="btn" onclick="openListModal()">📝 Lista</button>
    <button class="btn" onclick="openHabitModal()">🌿 Hábito</button></div>`);

  window.openDayItemModal = async (date, kind, pid, sid, ev) => {
    await loadSubs();
    ev = ev || {};
    const k = ev.item_kind || kind;
    pid = ev.project_id || pid; sid = ev.subproject_id || sid;
    openModal(ev.id ? 'Editar item' : 'Agendar item', `<input type="hidden" id="f_id" value="${+ev.id || 0}"><div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(ev.title || '')}"></div>
      <div class="form-row"><div class="form-group"><label>Tipo</label><select id="f_kind" class="form-control"><option value="event" ${k === 'block' ? '' : 'selected'}>Evento</option><option value="block" ${k === 'block' ? 'selected' : ''}>Bloco de tempo</option></select></div>
      <div class="form-group"><label>Data</label><input type="date" id="f_date" class="form-control" value="${esc(ev.event_date || date || H.today)}"></div></div>
      <div class="form-row"><div class="form-group"><label>Início</label><input type="time" id="f_start" class="form-control" value="${esc((ev.start_time || '').slice(0, 5))}"></div><div class="form-group"><label>Fim</label><input type="time" id="f_end" class="form-control" value="${esc((ev.end_time || '').slice(0, 5))}"></div></div>
      ${projSubFields(pid, sid)}${recFields(ev.recurrence_type, ev.recurrence_days)}
      <div class="form-group"><label>Repetir até (opcional)</label><input type="date" id="f_until" class="form-control" value="${esc(ev.recurrence_until || '')}"></div>
      <div class="form-group"><label>Descrição</label><textarea id="f_desc" class="form-control" rows="2">${esc(ev.description || '')}</textarea></div>${footer('saveDayItem()')}`);
  };
  window.saveDayItem = async () => {
    await api('save_event', { id: val('f_id'), title: val('f_title'), item_kind: val('f_kind'), event_date: val('f_date'), start_time: val('f_start') || null, end_time: val('f_end') || null, project_id: val('f_project'), subproject_id: val('f_sub'), recurrence_type: val('f_rec'), recurrence_days: recDays(), recurrence_until: val('f_until') || null, description: val('f_desc') });
    reload();
  };
  window._dayItems = [];
  window.openDayDetail = async (date) => {
    const [y, m] = date.split('-').map(Number);
    const items = (await monthItems(y, m - 1))[date] || [];
    window._dayItems = items;
    const icon = (it) => (it.kind === 'task' ? '✅' : it.kind === 'habit' ? '🌿' : it.kind === 'block' ? '⏱️' : '📌');
    const body = items.length ? items.map((it, i) => `<div style="padding:10px 12px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;background:var(--surface-soft);">
        <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start;">
          <div><strong>${icon(it)} ${esc(it.title)}</strong>
            <div class="muted" style="font-size:12px;">${it.time ? '🕒 ' + esc(it.time) + (it.end_time ? ' – ' + esc(it.end_time) : '') : 'Dia todo'}${it.kind === 'task' ? ' • ' + (it.status === 'done' ? 'Concluída' : 'Pendente') : ''}${it.kind === 'habit' ? ' • ' + (it.done ? 'Feito' : 'Não feito') : ''}${it.project_title ? ' • ' + esc(it.project_title) + (it.subproject_title ? ' / ' + esc(it.subproject_title) : '') : ''}${it.recurrence_type && it.recurrence_type !== 'none' ? ' • 🔁 ' + (it.recurrence_type === 'weekly' ? 'Semanal' : 'Mensal') : ''}</div>
            ${it.description ? `<div style="font-size:13px;margin-top:4px;white-space:pre-wrap;">${esc(it.description)}</div>` : ''}</div>
          <div style="display:flex;gap:4px;flex-shrink:0;">
            ${it.kind === 'task' ? `<button class="btn btn-sm" onclick="dayToggleTask(${i})">${it.status === 'done' ? 'Reabrir' : 'Concluir'}</button><button class="btn btn-sm" onclick="dayEdit(${i})">Editar</button>` : ''}
            ${it.kind === 'habit' ? `<button class="btn btn-sm" onclick="toggleHabitLog(${it.id}, '${esc(date)}')">${it.done ? 'Desmarcar' : 'Marcar'}</button>` : ''}
            ${it.kind === 'event' || it.kind === 'block' ? `<button class="btn btn-sm" onclick="dayEdit(${i})">Editar</button><button class="btn btn-sm btn-danger" onclick="deleteEvent(${it.id})">✕</button>` : ''}
          </div></div></div>`).join('') : '<div class="empty-state">Nada agendado para este dia.</div>';
    openModal(date.split('-').reverse().join('/'), `${body}<div style="display:flex;justify-content:flex-end;margin-top:10px;"><button class="btn btn-primary" onclick="openDayItemModal('${esc(date)}')">+ Agendar item</button></div>`);
  };
  window.dayEdit = (i) => {
    const it = window._dayItems[i];
    if (it.kind === 'task') openTaskModal(null, null, Object.assign({}, it, { id: it.id }));
    else openDayItemModal(it.event_date, it.item_kind, null, null, it);
  };
  window.dayToggleTask = async (i) => { await api('toggle_task', { id: window._dayItems[i].id }); reload(); };
  window.deleteEvent = async (id) => { if (confirm('Excluir este evento?')) { await api('delete_event', { id }); reload(); } };

  /* ---------- tasks ---------- */
  window.openTaskModal = async (pid, sid, t) => {
    await loadSubs();
    t = t || {};
    pid = t.project_id || pid; sid = t.subproject_id || sid;
    const imp = t.importance || 'media';
    openModal(t.id ? 'Editar tarefa' : 'Nova tarefa', `<input type="hidden" id="f_id" value="${+t.id || 0}"><div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(t.title || '')}"></div>
      <div class="form-row-3"><div class="form-group"><label>Prazo</label><input type="date" id="f_date" class="form-control" value="${esc(t.due_date || '')}"></div><div class="form-group"><label>Hora</label><input type="time" id="f_time" class="form-control" value="${esc((t.due_time || '').slice(0, 5))}"></div>
      <div class="form-group"><label>Importância</label><select id="f_imp" class="form-control">${[['alta', 'Alta'], ['media', 'Média'], ['baixa', 'Baixa']].map((o) => `<option value="${o[0]}" ${imp === o[0] ? 'selected' : ''}>${o[1]}</option>`).join('')}</select></div></div>
      ${projSubFields(pid, sid)}
      <label style="display:flex;gap:6px;align-items:center;margin-bottom:10px;"><input type="checkbox" id="f_cal" ${+t.show_on_calendar ? 'checked' : ''}> Mostrar no calendário</label>${recFields(t.recurrence_type, t.recurrence_days)}
      <div class="form-group"><label>Descrição</label><textarea id="f_desc" class="form-control" rows="2">${esc(t.description || '')}</textarea></div>${footer('saveTask()')}`);
  };
  window.saveTask = async () => {
    await api('save_task', { id: val('f_id'), title: val('f_title'), due_date: val('f_date') || null, due_time: val('f_time') || null, importance: val('f_imp'), show_on_calendar: chk('f_cal'), project_id: val('f_project'), subproject_id: val('f_sub'), recurrence_type: val('f_rec'), recurrence_days: recDays(), description: val('f_desc') });
    reload();
  };
  window.toggleTask = async (id) => { await api('toggle_task', { id }); reload(); };
  window.deleteTask = async (id) => { if (confirm('Excluir esta tarefa?')) { await api('delete_task', { id }); reload(); } };

  /* ---------- projects / notes ---------- */
  window.openProjectModal = (p) => { p = p || {}; openModal(p.id ? 'Editar projeto' : 'Novo projeto', `<input type="hidden" id="f_id" value="${+p.id || 0}"><div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(p.title || '')}"></div>
    <div class="form-group"><label>Descrição</label><textarea id="f_desc" class="form-control" rows="3">${esc(p.description || '')}</textarea></div>
    <div class="form-group"><label>Cor</label><input type="color" id="f_color" value="${esc(p.color || '#4B6A88')}"></div>${footer('saveProject()')}`); };
  window.saveProject = async () => { const r = await api('save_project', { id: val('f_id'), title: val('f_title'), description: val('f_desc'), color: val('f_color') }); location.href = '/?page=projects&id=' + r.id; };
  window.deleteProject = async (id) => { if (confirm('Excluir o projeto e tudo ligado a ele?')) { await api('delete_project', { id }); location.href = '/?page=projects'; } };
  window.openSubprojectModal = (pid, sp) => { sp = sp || {}; openModal(sp.id ? 'Editar subprojeto' : 'Novo subprojeto', `<input type="hidden" id="f_pid" value="${+pid}"><input type="hidden" id="f_id" value="${+sp.id || 0}"><div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(sp.title || '')}"></div>
    <div class="form-group"><label>Descrição</label><textarea id="f_desc" class="form-control" rows="3">${esc(sp.description || '')}</textarea></div>${footer('saveSubproject()')}`); };
  window.saveSubproject = async () => { await api('save_subproject', { id: val('f_id'), project_id: val('f_pid'), title: val('f_title'), description: val('f_desc') }); reload(); };
  window.deleteSubproject = async (id, pid) => { if (confirm('Excluir o subprojeto?')) { await api('delete_subproject', { id }); location.href = '/?page=projects&id=' + pid; } };
  window.openNoteModal = (pid, sid, n) => { n = n || {}; openModal(n.id ? 'Editar nota' : 'Nova nota', `<input type="hidden" id="f_id" value="${+n.id || 0}"><input type="hidden" id="f_pid" value="${+pid}"><input type="hidden" id="f_sid" value="${+sid || ''}">
    <div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(n.title || '')}"></div>
    <div class="form-group"><label>Conteúdo</label><textarea id="f_desc" class="form-control" rows="6">${esc(n.content || '')}</textarea></div>${footer('saveNote()')}`); };
  window.saveNote = async () => { await api('save_note', { id: val('f_id'), project_id: val('f_pid'), subproject_id: val('f_sid'), title: val('f_title'), content: val('f_desc') }); reload(); };
  window.deleteNote = async (id) => { if (confirm('Excluir a nota?')) { await api('delete_note', { id }); reload(); } };

  /* ---------- lists ---------- */
  window.openListModal = async () => { await loadSubs(); openModal('Nova lista', `<div class="form-group"><label>Título</label><input id="f_title" class="form-control"></div>${projSubFields()}${footer('saveList()')}`); };
  window.saveList = async () => { await api('save_list', { title: val('f_title'), project_id: val('f_project'), subproject_id: val('f_sub') }); reload(); };
  window.deleteList = async (id) => { if (confirm('Excluir a lista?')) { await api('delete_list', { id }); reload(); } };
  window.addListItem = (e, listId) => {
    e.preventDefault();
    const inp = e.target.querySelector('input[type=text], input:not([type=hidden])');
    if (!inp || !inp.value.trim()) return false;
    api('add_list_item', { list_id: listId, content: inp.value }).then(reload);
    return false;
  };
  window.deleteListItem = async (id) => { await api('delete_list_item', { id }); reload(); };
  window.toggleListItem = async (id) => { await api('toggle_list_item', { id }); reload(); };
  window.editListItem = (id, content) => editText('Editar tópico', content, async (v) => { await api('update_list_item', { id, content: v }); reload(); });

  /* ---------- goals / vision board ---------- */
  window.openImageLightbox = (url, desc) => openModal(desc || 'Imagem', `<img src="${esc(url)}" style="max-width:100%;border-radius:10px;">`);
  window.openGoalModal = (g) => { g = g || {}; openModal(g.id ? 'Editar objetivo' : 'Novo objetivo', `<input type="hidden" id="f_id" value="${+g.id || 0}">
    <div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(g.title || '')}"></div>
    <div class="form-group"><label>Descrição</label><textarea id="f_desc" class="form-control" rows="3">${esc(g.description || '')}</textarea></div>
    <div class="form-group"><label>Projeto vinculado</label><select id="f_project" class="form-control">${projectOptions(g.project_id)}</select></div>
    <div class="form-group"><label>Imagem ${g.image_path ? '(envie outra para substituir)' : ''}</label><input type="file" id="f_img" accept="image/*" class="form-control">${g.image_path ? '<label style="display:flex;gap:6px;align-items:center;margin-top:6px;font-size:13px;"><input type="checkbox" id="f_rmimg"> Remover imagem atual</label>' : ''}</div>${footer('saveGoal()')}`); };
  window.saveGoal = async () => {
    const fd = new FormData();
    fd.append('id', val('f_id')); fd.append('title', val('f_title')); fd.append('description', val('f_desc')); fd.append('project_id', val('f_project'));
    const f = $('#f_img').files[0]; if (f) fd.append('image', f);
    if (chk('f_rmimg')) fd.append('remove_image', '1');
    await api('save_goal', fd); reload();
  };
  window.deleteGoal = async (id) => { if (confirm('Excluir o objetivo, suas metas, notas e imagem?')) { await api('delete_goal', { id }); reload(); } };
  window.addGoalItem = (e, goalId) => { e.preventDefault(); const i = e.target.querySelector('input'); if (!i || !i.value.trim()) return false; api('save_goal_item', { goal_id: goalId, content: i.value }).then(reload); return false; };
  window.toggleGoalItem = async (id) => { await api('toggle_goal_item', { id }); reload(); };
  window.editGoalItem = (id, content) => editText('Editar meta', content, async (v) => { await api('save_goal_item', { id, content: v }); reload(); });
  window.deleteGoalItem = async (id) => { await api('delete_goal_item', { id }); reload(); };
  window.addGoalNote = (goalId) => editText('Nova nota', '', async (v) => { await api('save_goal_note', { goal_id: goalId, content: v }); reload(); }, true);
  window.editGoalNote = (id, content) => editText('Editar nota', content, async (v) => { await api('save_goal_note', { id, content: v }); reload(); }, true);
  window.deleteGoalNote = async (id) => { if (confirm('Excluir a nota?')) { await api('delete_goal_note', { id }); reload(); } };
  window.openVisionDetailModal = (url, title, desc, proj) => openModal(title, `<img src="${esc(url)}" style="max-width:100%;border-radius:10px;">
    ${desc ? `<p style="white-space:pre-wrap;">${esc(desc)}</p>` : '<p class="muted">Sem descrição.</p>'}${proj ? `<p class="muted">Projeto: ${esc(proj)}</p>` : ''}`);

  /* ---------- lifestyle ---------- */
  window.openHabitModal = async (h) => { await loadSubs(); h = h || {}; openModal(h.id ? 'Editar hábito' : 'Novo hábito', `<input type="hidden" id="f_id" value="${+h.id || 0}"><div class="form-group"><label>Título</label><input id="f_title" class="form-control" value="${esc(h.title || '')}"></div>
    <div class="form-row"><div class="form-group"><label>Meta semanal (dias)</label><input type="number" id="f_goal" min="1" max="7" value="${+h.weekly_goal || 3}" class="form-control"></div><div class="form-group"><label>Horário</label><input type="time" id="f_time" class="form-control" value="${esc((h.scheduled_time || '').slice(0, 5))}"></div></div>
    <div class="form-group"><label>Projeto</label><select id="f_project" class="form-control">${projectOptions(h.project_id)}</select></div>
    <label style="display:flex;gap:6px;align-items:center;margin-bottom:8px;"><input type="checkbox" id="f_cal" ${h.id ? (+h.show_on_calendar ? 'checked' : '') : ''}> Mostrar no calendário</label>
    <div class="form-group"><label>Dias no calendário</label><div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;">${DOW.map((d, i) => `<label style="display:flex;gap:3px;"><input type="checkbox" class="f_wd" value="${i + 1}" ${wdChecked(h.recurrence_days, i)}>${d}</label>`).join('')}</div></div>${footer('saveHabit()')}`); };
  window.saveHabit = async () => { await api('save_habit', { id: val('f_id'), title: val('f_title'), weekly_goal: val('f_goal'), scheduled_time: val('f_time') || null, project_id: val('f_project'), show_on_calendar: chk('f_cal'), recurrence_days: recDays() }); reload(); };
  window.deleteHabit = async (id) => { if (confirm('Excluir o hábito?')) { await api('delete_habit', { id }); reload(); } };
  window.toggleHabitLog = async (id, date, el) => { await api('toggle_habit_log', { habit_id: id, log_date: date }); reload(); };

  window.openWeightGoalModal = (g) => { g = g || {}; openModal('Meta de peso', `<div class="form-row"><div class="form-group"><label>Peso inicial (kg)</label><input id="f_start" class="form-control" value="${esc(g.start_weight || '')}"></div><div class="form-group"><label>Peso desejado (kg)</label><input id="f_target" class="form-control" value="${esc(g.target_weight || '')}"></div></div>
    <div class="form-group"><label>Data-alvo</label><input type="date" id="f_date" class="form-control" value="${esc(g.target_date || '')}"></div>
    <div class="form-group"><label>Observações</label><textarea id="f_desc" class="form-control" rows="2">${esc(g.notes || '')}</textarea></div>${footer('saveWeightGoal()')}`); };
  window.saveWeightGoal = async () => { await api('save_weight_goal', { start_weight: val('f_start'), target_weight: val('f_target'), target_date: val('f_date') || null, notes: val('f_desc') }); reload(); };
  window.saveWeightLog = (e) => {
    e.preventDefault();
    const f = e.target;
    const g = (n) => (f.elements[n] ? f.elements[n].value : '');
    api('save_weight_log', { weight: g('weight'), log_date: g('log_date') || H.today, note: g('note') }).then(reload);
    return false;
  };
  window.deleteWeightLog = async (id) => { if (confirm('Excluir a pesagem?')) { await api('delete_weight_log', { id }); reload(); } };

  /* ---------- widgets / quick notes ---------- */
  window.openWidgetsModal = () => {
    const cat = window.HOLOCRON_WIDGET_CATALOG || {}, on = window.HOLOCRON_WIDGETS || [];
    const label = (v) => (typeof v === 'string' ? v : (v.title || v.label || v.name || ''));
    openModal('Personalizar widgets', Object.keys(cat).map((k) => `<label style="display:flex;gap:8px;margin-bottom:8px;"><input type="checkbox" class="f_w" value="${esc(k)}" ${on.includes(k) ? 'checked' : ''}> ${esc(label(cat[k]) || k)}</label>`).join('') + footer('saveWidgets()'));
  };
  function initWidgetDrag() {
    const grid = $('#widgetsGrid'); if (!grid) return;
    let dragged = null;
    grid.querySelectorAll('.widget-handle').forEach((h) => {
      const w = h.closest('.widget');
      h.addEventListener('mousedown', () => { w.draggable = true; });
      h.addEventListener('mouseup', () => { w.draggable = false; });
    });
    grid.querySelectorAll('.widget').forEach((w) => {
      w.addEventListener('dragstart', (e) => { dragged = w; w.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', w.dataset.w); } catch (x) {} });
      w.addEventListener('dragend', () => { w.draggable = false; w.classList.remove('dragging'); grid.querySelectorAll('.drag-over').forEach((x) => x.classList.remove('drag-over')); });
      w.addEventListener('dragover', (e) => { if (!dragged || dragged === w) return; e.preventDefault(); w.classList.add('drag-over'); });
      w.addEventListener('dragleave', () => w.classList.remove('drag-over'));
      w.addEventListener('drop', async (e) => {
        e.preventDefault(); w.classList.remove('drag-over');
        if (!dragged || dragged === w) return;
        const kids = [...grid.children];
        if (kids.indexOf(dragged) < kids.indexOf(w)) w.after(dragged); else w.before(dragged);
        await api('save_widgets', { widgets: [...grid.querySelectorAll('.widget')].map((x) => x.dataset.w) });
      });
    });
  }
  window.saveWidgets = async () => {
    const checked = [...document.querySelectorAll('.f_w:checked')].map((c) => c.value);
    const cur = (window.HOLOCRON_WIDGETS || []).filter((k) => checked.includes(k));
    await api('save_widgets', { widgets: cur.concat(checked.filter((k) => !cur.includes(k))) }); reload();
  };
  function initQuickNotes() {
    const t = $('#quickNotesInput'); if (!t) return;
    let timer, dirty = false; const st = $('#quickNotesStatus');
    const send = (keep) => {
      clearTimeout(timer); if (!dirty) return; dirty = false;
      const body = JSON.stringify({ quick_notes: t.value });
      return fetch('/api.php?action=save_quick_notes', { method: 'POST', keepalive: !!keep, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': H.csrf }, body })
        .then((r) => r.json()).then((j) => { if (!j.ok) throw new Error(j.error); st.textContent = 'Salvo ✓'; })
        .catch(() => { dirty = true; st.textContent = 'Não salvou — recarregue a página e entre de novo'; });
    };
    t.addEventListener('input', () => { dirty = true; st.textContent = 'Salvando...'; clearTimeout(timer); timer = setTimeout(() => send(false), 700); });
    t.addEventListener('blur', () => send(false));
    window.addEventListener('pagehide', () => send(true));
    document.addEventListener('visibilitychange', () => { if (document.hidden) send(true); });
  }

  /* ---------- charts ---------- */
  function drawChart(id, cfg) {
    const c = document.getElementById(id); if (!c || !window.Chart) return;
    if (charts[id]) charts[id].destroy();
    if (window.Chart) { Chart.defaults.color = cssv('--text-muted'); Chart.defaults.borderColor = cssv('--border'); }
    charts[id] = new Chart(c, cfg);
  }
  async function tasksChart(id, period, btn) {
    if (btn) { btn.parentElement.querySelectorAll('.btn').forEach((b) => b.classList.remove('active')); btn.classList.add('active'); }
    const j = await api('tasks_chart', { period });
    drawChart(id, { type: 'bar', data: { labels: j.labels, datasets: [{ label: 'Tarefas concluídas', data: j.counts, backgroundColor: cssv('--chart'), borderRadius: 6 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
  }
  window.loadTasksChart = (p, b) => tasksChart('tasksHistoryChart', p, b);
  window.loadDashboardChart = (p, b) => tasksChart('dashTasksChart', p, b);
  function initWeightChart() {
    const c = $('#weightChart'); if (!c) return;
    let logs = []; try { logs = JSON.parse(c.dataset.logs || '[]'); } catch (e) {}
    const target = parseFloat(c.dataset.target);
    const ds = [{ label: 'Peso (kg)', data: logs.map((l) => +l.weight), borderColor: cssv('--chart'), backgroundColor: cssv('--accent-soft'), tension: .3, fill: true }];
    if (!isNaN(target)) ds.push({ label: 'Meta', data: logs.map(() => target), borderColor: cssv('--ok'), borderDash: [6, 6], pointRadius: 0 });
    drawChart('weightChart', { type: 'line', data: { labels: logs.map((l) => (l.log_date || '').split('-').reverse().slice(0, 2).join('/')), datasets: ds }, options: { responsive: true, maintainAspectRatio: false } });
  }

  /* ---------- calendars ---------- */
  const calCache = {};
  async function monthItems(y, m) {
    const key = y + '-' + pad(m + 1);
    if (!calCache[key]) calCache[key] = (await api('calendar_month', { month: key })).items || {};
    return calCache[key];
  }
  function gridDays(y, m) {
    const first = new Date(y, m, 1), start = new Date(y, m, 1 - ((first.getDay() + 6) % 7));
    return Array.from({ length: 42 }, (_, i) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + i));
  }
  const itemLabel = (it) => (it.time ? it.time + ' ' : '') + it.title;
  const chipCls = (it) => 'cal-chip' + (it.kind === 'task' ? ' kind-task' : it.kind === 'habit' ? ' kind-habit' : it.kind === 'block' ? ' kind-block' : '');

  let mini = { y: 0, m: 0 };
  async function renderMini() {
    const mount = $('#miniCalendarMount'); if (!mount) return;
    const items = await monthItems(mini.y, mini.m);
    const sel = window.selectedMiniDate;
    mount.innerHTML = `<div class="mini-cal-head"><button class="btn btn-sm btn-icon" id="mcPrev">◀</button><span>${MONTHS[mini.m]} ${mini.y}</span><button class="btn btn-sm btn-icon" id="mcNext">▶</button></div>
      <div class="mini-cal-grid">${DOW.map((d) => `<div class="mini-cal-dow">${d[0]}</div>`).join('')}${gridDays(mini.y, mini.m).map((d) => {
        const s = ymd(d);
        return `<button type="button" class="mini-cal-day${d.getMonth() !== mini.m ? ' other-month' : ''}${s === H.today ? ' today' : ''}${s === sel ? ' selected' : ''}" data-d="${s}">${d.getDate()}${(items[s] || []).length ? '<div class="mini-cal-dot"></div>' : '<div style="height:7px"></div>'}</button>`;
      }).join('')}</div>`;
    $('#mcPrev').onclick = () => { mini.m--; if (mini.m < 0) { mini.m = 11; mini.y--; } renderMini(); };
    $('#mcNext').onclick = () => { mini.m++; if (mini.m > 11) { mini.m = 0; mini.y++; } renderMini(); };
    mount.querySelectorAll('.mini-cal-day').forEach((b) => (b.onclick = () => { window.selectedMiniDate = b.dataset.d; renderMini(); renderMiniAgenda(); }));
  }
  async function renderMiniAgenda() {
    const box = $('#miniDayAgenda'); if (!box) return;
    const d = window.selectedMiniDate || H.today;
    const [y, m] = d.split('-').map(Number);
    const items = (await monthItems(y, m - 1))[d] || [];
    $('#miniSelectedLabel').textContent = '(' + d.split('-').reverse().slice(0, 2).join('/') + ')';
    box.innerHTML = items.length ? items.map((it) => `<div class="${chipCls(it)}" style="margin-bottom:4px;white-space:normal;">${it.kind === 'task' ? '✅ ' : it.kind === 'habit' ? '🌿 ' : '📌 '}${esc(itemLabel(it))}</div>`).join('') : 'Nada agendado.';
  }

  let main = { y: 0, m: 0 };
  async function renderMain() {
    const mount = $('#mainCalendarMount'); if (!mount) return;
    $('#mainCalTitle').textContent = MONTHS[main.m] + ' ' + main.y;
    const items = await monthItems(main.y, main.m);
    mount.innerHTML = `<div class="cal-grid">${DOW.map((d) => `<div class="cal-dow-cell">${d}</div>`).join('')}${gridDays(main.y, main.m).map((d) => {
      const s = ymd(d), its = items[s] || [];
      return `<div class="cal-cell${d.getMonth() !== main.m ? ' other-month' : ''}${s === H.today ? ' today' : ''}" data-d="${s}"><div class="cal-day-num">${d.getDate()}</div>${its.slice(0, 4).map((it) => `<div class="${chipCls(it)}" title="${esc(it.title)}">${esc(itemLabel(it))}</div>`).join('')}${its.length > 4 ? `<div class="muted" style="font-size:11px;">+${its.length - 4} mais</div>` : ''}</div>`;
    }).join('')}</div>`;
    mount.querySelectorAll('.cal-cell').forEach((c) => (c.onclick = () => openDayDetail(c.dataset.d)));
  }
  window.shiftMainCal = (n) => { main.m += n; if (main.m > 11) { main.m = 0; main.y++; } if (main.m < 0) { main.m = 11; main.y--; } renderMain(); };
  window.goTodayMainCal = () => { const t = new Date(); main = { y: t.getFullYear(), m: t.getMonth() }; renderMain(); };

  /* ---------- init ---------- */
  document.addEventListener('DOMContentLoaded', () => { const b = $('#themeBtn'); if (b) b.textContent = document.documentElement.dataset.theme === 'dark' ? '☀️' : '🌙'; });
  document.addEventListener('DOMContentLoaded', () => {
    const [ty, tm] = (H.today || ymd(new Date())).split('-').map(Number);
    mini = { y: ty, m: tm - 1 }; main = { y: ty, m: tm - 1 };
    window.selectedMiniDate = H.today;
    renderMini(); renderMiniAgenda(); renderMain(); initWidgetDrag();
    initQuickNotes(); initWeightChart();
    if ($('#dashTasksChart')) tasksChart('dashTasksChart', 'week', document.querySelector('[onclick*="loadDashboardChart(\'week\'"]'));
    if ($('#tasksHistoryChart')) tasksChart('tasksHistoryChart', 'week');
  });
})();
