const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let yo = null, apuntes = [], materiasCargadas = false;

async function api(a, data) {
  const o = {};
  if (data) {
    o.method = 'POST';
    if (data instanceof FormData) o.body = data;
    else { o.headers = {'Content-Type': 'application/json'}; o.body = JSON.stringify(data); }
  }
  const r = await fetch('api.php?a=' + a, o);
  const j = await r.json().catch(() => ({error: 'Respuesta inválida del servidor'}));
  if (!r.ok) throw new Error(j.error || 'Error');
  return j;
}
function aviso(t, ok) {
  const m = $('#msg'); m.textContent = t; m.className = ok ? 'ok' : 'err'; m.hidden = false;
  clearTimeout(aviso.t); aviso.t = setTimeout(() => m.hidden = true, 3500);
}
const intentar = f => async (...x) => { try { await f(...x); } catch (e) { aviso(e.message); } };
const hayVacios = form => [...form.querySelectorAll('[required]')].some(e => !e.value.trim());

// ---------- sesión ----------
async function iniciar() {
  yo = (await api('me')).u;
  $('#auth').hidden = !!yo; $('#app').hidden = !yo;
  if (!yo) return;
  $('#quien').textContent = yo.nombre + ' ' + yo.apellido + ' · ' + yo.curso;
  $('#nav-admin').hidden = yo.rol !== 'admin';
  if (!materiasCargadas) {
    const ms = await api('materias');
    $$('.sel-materia').forEach(s => {
      const primera = s.id === 'filtro-materia' ? '<option value="">Todas las materias</option>' : '<option value="">Elegí una materia</option>';
      s.innerHTML = primera + ms.map(m => `<option value="${m.id}">${esc(m.nombre)}</option>`).join('');
    });
    materiasCargadas = true;
  }
  $('#f-grupo [name=fecha]').min = new Date().toISOString().slice(0, 10);
  ver('apuntes');
}
$$('[data-auth]').forEach(b => b.onclick = () => {
  $$('[data-auth]').forEach(x => x.classList.toggle('on', x === b));
  $('#f-login').hidden = b.dataset.auth !== 'login';
  $('#f-registro').hidden = b.dataset.auth !== 'registro';
});
for (const id of ['login', 'registro']) {
  $('#f-' + id).onsubmit = intentar(async e => {
    e.preventDefault();
    if (hayVacios(e.target)) return aviso('Completá todos los campos');
    await api(id, Object.fromEntries(new FormData(e.target)));
    e.target.reset(); await iniciar();
  });
}
$('#salir').onclick = intentar(async () => { await api('logout'); materiasCargadas = false; await iniciar(); });

// ---------- navegación ----------
const cargas = {apuntes: cargarApuntes, grupos: cargarGrupos, ranking: cargarRanking, perfil: cargarPerfil, admin: cargarReportes};
function ver(v) {
  $$('main > section').forEach(s => s.hidden = s.id !== 'v-' + v);
  $$('#nav button').forEach(b => b.classList.toggle('on', b.dataset.v === v));
  intentar(cargas[v])();
}
$$('#nav button').forEach(b => b.onclick = () => ver(b.dataset.v));

// ---------- apuntes ----------
async function cargarApuntes() { apuntes = await api('apuntes'); pintarApuntes(); }
function pintarApuntes() {
  const q = $('#buscar').value.trim().toLowerCase(), m = $('#filtro-materia').value;
  const l = apuntes.filter(a => (!m || a.materia_id == m) && a.titulo.toLowerCase().includes(q));
  $('#lista-apuntes').innerHTML = l.length ? l.map(a => `
    <article class="card">
      <span class="meta">${esc(a.materia)} · ${a.anio}° año</span>
      <h3>${esc(a.titulo)}</h3><p>${esc(a.descripcion)}</p>
      <small>Subido por ${esc(a.autor)}</small>
      <div class="row">
        <a href="${esc(a.archivo ? 'uploads/' + a.archivo : a.enlace)}" target="_blank" rel="noopener"><button type="button">Abrir</button></a>
        <button data-vota="${a.id}" ${Number(a.votado) ? 'disabled' : ''}>${Number(a.votado) ? 'Votaste' : 'Me sirvió'} (${a.votos})</button>
        <button class="link" data-rep="${a.id}">Reportar</button>
      </div>
    </article>`).join('') : '<p class="vacio">No hay apuntes con ese filtro. Probá otra búsqueda o subí el primero.</p>';
}
$('#buscar').oninput = pintarApuntes;
$('#filtro-materia').onchange = pintarApuntes;

$('#f-apunte').onsubmit = intentar(async e => {
  e.preventDefault();
  const f = e.target;
  if (hayVacios(f)) return aviso('Completá todos los campos');
  if (!f.archivo.files.length && !f.enlace.value.trim()) return aviso('Adjuntá un archivo o pegá un enlace');
  await api('subir', new FormData(f));
  f.reset(); aviso('Apunte publicado', true); await cargarApuntes();
});

// ---------- grupos ----------
async function cargarGrupos() {
  const gs = await api('grupos');
  $('#lista-grupos').innerHTML = gs.length ? gs.map(g => {
    const libres = g.cupo - g.inscriptos, anotado = Number(g.anotado);
    return `<article class="card">
      <span class="meta">${esc(g.materia)}</span>
      <h3>${esc(g.tema)}</h3>
      <p>${esc(g.fecha)} a las ${esc(g.hora)} · ${esc(g.lugar)}</p>
      <div class="row">
        <span class="${libres > 0 ? 'libre' : 'lleno'}">${libres > 0 ? libres + (libres === 1 ? ' lugar libre' : ' lugares libres') : 'Completo'}</span>
        <button data-unir="${g.id}" ${anotado || libres <= 0 ? 'disabled' : ''}>${anotado ? 'Ya estás anotado' : 'Sumarme'}</button>
      </div></article>`;
  }).join('') : '<p class="vacio">Todavía no hay grupos próximos. Armá el primero.</p>';
}
$('#f-grupo').onsubmit = intentar(async e => {
  e.preventDefault();
  const f = e.target, d = Object.fromEntries(new FormData(f));
  if (hayVacios(f)) return aviso('Completá todos los campos');
  if (Number(d.cupo) < 2) return aviso('El cupo mínimo es 2 personas');
  if (new Date(d.fecha + 'T' + d.hora) < new Date()) return aviso('La fecha y hora no pueden estar en el pasado');
  await api('crear_grupo', d);
  f.reset(); f.cupo.value = 4; aviso('Grupo creado', true); await cargarGrupos();
});

// ---------- ranking / perfil / admin ----------
async function cargarRanking() {
  const r = await api('ranking');
  $('#lista-ranking').innerHTML = r.length ? r.map(u =>
    `<li><strong>${esc(u.nombre)} ${esc(u.apellido)}</strong> (${esc(u.curso)}) — ${u.puntos} puntos
     <br><small>${u.apuntes} apuntes · ${u.votos} votos recibidos</small></li>`).join('')
    : '<p class="vacio">El ranking arranca cuando alguien suba un apunte.</p>';
}
async function cargarPerfil() {
  const p = await api('perfil');
  $('#datos-perfil').innerHTML = `<p><strong>${esc(yo.nombre)} ${esc(yo.apellido)}</strong> · ${esc(yo.curso)}</p>`;
  $('#mis-apuntes').innerHTML = p.apuntes.map(a =>
    `<li>${esc(a.titulo)} (${esc(a.materia)}) — ${a.votos} votos${Number(a.oculto) ? ' · oculto por un administrador' : ''}</li>`).join('') || '<li class="vacio">Todavía no subiste apuntes.</li>';
  $('#mis-grupos').innerHTML = p.grupos.map(g =>
    `<li>${esc(g.tema)} (${esc(g.materia)}) — ${esc(g.fecha)} ${esc(g.hora)}, ${esc(g.lugar)}</li>`).join('') || '<li class="vacio">No estás anotado en ningún grupo.</li>';
}
async function cargarReportes() {
  const r = await api('admin_reportes');
  $('#lista-reportes').innerHTML = r.length ? r.map(x => `
    <div class="item"><div><strong>${esc(x.titulo)}</strong>${Number(x.oculto) ? ' (oculto)' : ''}<br>
      <small>Motivo: ${esc(x.motivo)} · reportó ${esc(x.reporta)}</small></div>
      <div class="row">
        <button data-adm="ocultar" data-id="${x.apunte_id}">${Number(x.oculto) ? 'Mostrar' : 'Ocultar'}</button>
        <button class="danger" data-adm="eliminar" data-id="${x.apunte_id}">Eliminar</button>
        <button data-adm="descartar" data-id="${x.id}">Descartar reporte</button>
      </div></div>`).join('') : '<p class="vacio">No hay reportes pendientes.</p>';
}

// ---------- acciones por clic ----------
document.addEventListener('click', intentar(async e => {
  const b = e.target.closest('button'); if (!b) return;
  if (b.dataset.vota) { await api('votar', {id: b.dataset.vota}); await cargarApuntes(); }
  else if (b.dataset.rep) {
    const motivo = prompt('¿Por qué reportás este apunte? (archivo roto, otra materia...)');
    if (motivo && motivo.trim()) { await api('reportar', {id: b.dataset.rep, motivo}); aviso('Reporte enviado', true); }
  }
  else if (b.dataset.unir) { await api('unirse', {id: b.dataset.unir}); aviso('Te sumaste al grupo', true); await cargarGrupos(); }
  else if (b.dataset.adm) {
    if (b.dataset.adm === 'eliminar' && !confirm('¿Eliminar el apunte definitivamente?')) return;
    await api('admin_accion', {accion: b.dataset.adm, id: b.dataset.id}); await cargarReportes();
  }
}));

intentar(iniciar)();
