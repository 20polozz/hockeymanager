/* HockeyManager — interaccions de la interfície (sense dependències). */
(function () {
  var alertMsg = function (m) { var t = document.createElement('div'); t.className = 'live-toast live-toast-error is-on'; t.textContent = m; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 2200); };
  'use strict';
  var root = document.documentElement;

  function closeSidebar() { root.classList.remove('sidebar-open'); }

  document.addEventListener('click', function (ev) {
    var t = ev.target;
    if (!(t instanceof Element)) return;

    if (t.closest('[data-sidebar-open]')) {
      root.classList.add('sidebar-open');
      var first = document.querySelector('#sidebar .nav-link');
      if (first) first.focus();
      return;
    }
    if (t.closest('[data-sidebar-close]')) { closeSidebar(); return; }

    if (t.closest('[data-sidebar-collapse]')) {
      var collapsed = root.classList.toggle('sidebar-collapsed');
      try { localStorage.setItem('hm-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) { /* sense emmagatzematge */ }
      return;
    }

    var dismiss = t.closest('[data-dismiss]');
    if (dismiss) {
      var alert = dismiss.closest('.alert');
      if (alert) alert.remove();
      return;
    }

    // Tanca els desplegables oberts en clicar fora
    document.querySelectorAll('details.dropdown[open]').forEach(function (d) {
      if (!d.contains(t)) d.removeAttribute('open');
    });
  });

  // Només un desplegable obert alhora
  document.querySelectorAll('details.dropdown').forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open) return;
      document.querySelectorAll('details.dropdown[open]').forEach(function (o) {
        if (o !== d) o.removeAttribute('open');
      });
    });
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    closeSidebar();
    document.querySelectorAll('details.dropdown[open]').forEach(function (d) {
      d.removeAttribute('open');
      var s = d.querySelector('summary');
      if (s) s.focus();
    });
  });

  // Selector d'equip: s'aplica en canviar
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.form) sel.form.submit(); });
  });

  // Confirmació abans d'accions destructives
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Ressalta la fila d'equip marcada al formulari de jugador/a
  // (delegat: també funciona en contingut substituït en directe)
  document.addEventListener('change', function (ev) {
    var cb = ev.target;
    if (!cb.matches || !cb.matches('input[data-toggle-row]')) return;
    var row = cb.closest('.team-check');
    if (row) row.classList.toggle('is-on', cb.checked);
    if (cb.checked && row) { var d = row.querySelector('.team-check-dorsal input'); if (d && !d.value) d.focus(); }
  });

  // Amaga un camp quan es marca una casella (data-hide="id")
  document.querySelectorAll('input[data-hide]').forEach(function (cb) {
    var target = document.getElementById(cb.getAttribute('data-hide'));
    if (!target) return;
    var sync = function () {
      target.hidden = cb.checked;
      var inp = target.querySelector('input');
      if (inp) { inp.required = !cb.checked; if (cb.checked) inp.value = ''; }
    };
    cb.addEventListener('change', sync); sync();
  });

  // Mostra/amaga un camp lligat a una casella (data-reveal="id")
  document.querySelectorAll('input[data-reveal]').forEach(function (cb) {
    var target = document.getElementById(cb.getAttribute('data-reveal'));
    if (!target) return;
    cb.addEventListener('change', function () {
      target.hidden = !cb.checked;
      var inp = target.querySelector('input');
      if (inp) { inp.required = cb.checked; if (cb.checked) inp.focus(); }
    });
  });

  // Passar llista
  var roll = document.querySelector('form[data-attendance]');
  if (roll) {
    var items = roll.querySelectorAll('.roll-item');
    var counter = roll.querySelector('[data-count]');
    var refresh = function () {
      var marked = 0, present = 0;
      items.forEach(function (li) {
        var c = li.querySelector('input[type=radio]:checked');
        var v = c ? c.value : '';
        li.className = 'roll-item' + (v ? ' st-' + v : '');
        if (v) marked++;
        if (v === 'present' || v === 'retard') present++;
      });
      if (counter) counter.textContent = marked + '/' + items.length + ' marcats · ' + present + ' presents';
    };
    roll.addEventListener('change', refresh);
    refresh();
    var all = document.querySelector('[data-all-present]');
    if (all) all.addEventListener('click', function () {
      items.forEach(function (li) {
        if (li.hasAttribute('data-away')) return; // de baixa: ja ve marcada com a justificada
        var checked = li.querySelector('input[type=radio]:checked');
        if (!checked || checked.value === '') {
          var p = li.querySelector('input[value=present]');
          if (p) p.checked = true;
        }
      });
      refresh();
    });
    roll.querySelectorAll('[data-note-toggle]').forEach(function (b) {
      b.addEventListener('click', function () {
        var note = b.closest('.roll-item').querySelector('.roll-note');
        note.hidden = !note.hidden;
        if (!note.hidden) note.focus();
      });
    });
  }

  // Formulari de partit: mostra el resultat només si està disputat
  var scoreBox = document.getElementById('score-box');
  if (scoreBox) {
    document.querySelectorAll('input[data-status]').forEach(function (r) {
      r.addEventListener('change', function () { scoreBox.hidden = !(r.checked && r.value === 'jugat'); });
    });
  }

  // Acta: desplega les estadístiques de qui ha jugat
  var sheetCount = document.querySelector('[data-sheet-count]');
  var updateSheet = function () {
    var n = document.querySelectorAll('input[data-played]:checked').length;
    if (sheetCount) sheetCount.textContent = n + ' han jugat';
  };
  document.querySelectorAll('input[data-played]').forEach(function (cb) {
    cb.addEventListener('change', function () {
      var li = cb.closest('.sheet-item');
      li.classList.toggle('st-present', cb.checked);
      var st = li.querySelector('.sheet-stats');
      if (st) st.hidden = !cb.checked;
      updateSheet();
    });
  });
  updateSheet();

  // Convocatòria: comptador de seleccionades
  var pickCount = document.querySelector('[data-pick-count]');
  var updatePick = function () {
    var n = document.querySelectorAll('input[data-pick]:checked').length;
    if (pickCount) pickCount.textContent = n + ' convocades';
  };
  document.querySelectorAll('input[data-pick]').forEach(function (cb) {
    cb.addEventListener('change', function () { cb.closest('.pick').classList.toggle('is-on', cb.checked); updatePick(); });
  });
  updatePick();


  // Canvis en directe (sense recarregar ni moure la pàgina): formularis amb data-live.
  // S'envia per fetch i es substitueixen les seccions marcades amb id de la pàgina resultant.
  var LIVE_IDS = ['ev-hero', 'equips', 'convocades'];
  var toast = function (msg, type) {
    var t = document.createElement('div');
    t.className = 'live-toast live-toast-' + (type || 'success');
    t.textContent = msg;
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('is-on'); });
    setTimeout(function () { t.classList.remove('is-on'); setTimeout(function () { t.remove(); }, 300); }, 2200);
  };
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.matches || !form.matches('form[data-live]') || !window.fetch || !window.DOMParser) return;
    ev.preventDefault();
    var fd = new FormData(form);
    var btn = ev.submitter;
    if (btn && btn.name) fd.append(btn.name, btn.value);
    if (btn) btn.disabled = true;
    var openAdd = !!document.querySelector('.roster-add[open]');
    fetch(form.getAttribute('action'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var ids = form.getAttribute('data-live') ? form.getAttribute('data-live').split(',') : LIVE_IDS;
        ids.forEach(function (id) {
          var cur = document.getElementById(id), next = doc.getElementById(id);
          if (cur && next) cur.replaceWith(next);
        });
        var add = document.querySelector('.roster-add');
        if (add && openAdd) add.open = true;
        var alert = doc.querySelector('.alert');
        if (alert) toast(alert.textContent.trim(), alert.classList.contains('alert-error') ? 'error' : 'success');
      })
      .catch(function () { form.removeAttribute('data-live'); if (btn && btn.name) { var h = document.createElement('input'); h.type = 'hidden'; h.name = btn.name; h.value = btn.value; form.appendChild(h); } form.submit(); });
  });
  // Caselles de selecció també dins de contingut substituït
  document.addEventListener('change', function (ev) {
    var cb = ev.target;
    if (cb.matches && cb.matches('input[data-pick]') && cb.closest('.pick')) cb.closest('.pick').classList.toggle('is-on', cb.checked);
  });


  // Al mòbil, no obris el teclat sol en entrar a un formulari
  if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) {
    var af = document.querySelector('[autofocus]');
    if (af && document.activeElement === af) af.blur();
  }

  // Botó d'enrere a la capçalera: agafa l'enllaç «‹ …» de la pàgina (al mòbil substitueix l'enllaç de dins)
  var backLink = document.querySelector('main .back-link, .main .back-link');
  var topBack = document.querySelector('[data-topbar-back]');
  if (backLink && topBack) {
    topBack.href = backLink.getAttribute('href');
    var lbl = backLink.textContent.trim();
    topBack.setAttribute('aria-label', 'Torna a ' + lbl);
    topBack.title = 'Torna a ' + lbl;
    topBack.hidden = false;
    document.body.classList.add('has-topbar-back');
  }


  // Filtre en directe mentre s'escriu (input[data-filter="selector dels elements"])
  var norm = function (t) { return (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  document.querySelectorAll('input[data-filter]').forEach(function (inp) {
    var items = Array.prototype.slice.call(document.querySelectorAll(inp.getAttribute('data-filter')));
    var countEl = inp.getAttribute('data-filter-count') ? document.querySelector(inp.getAttribute('data-filter-count')) : null;
    var word = inp.getAttribute('data-filter-word') || '';
    var countItems = inp.getAttribute('data-filter-items') ? Array.prototype.slice.call(document.querySelectorAll(inp.getAttribute('data-filter-items'))) : items;
    var form = inp.form;
    if (form) form.addEventListener('submit', function (ev) { ev.preventDefault(); inp.blur(); });
    var run = function () {
      var q = norm(inp.value.trim());
      var shown = 0;
      items.forEach(function (el) {
        var ok = !q || norm(el.textContent).indexOf(q) !== -1;
        el.hidden = !ok; if (ok) shown++;
      });
      if (countEl && word) {
        var base = countItems.length;
        var vis = countItems.filter(function (el) { return !el.hidden; }).length;
        countEl.textContent = (q ? vis + ' de ' + base : base) + ' ' + word;
      }
    };
    inp.addEventListener('input', run);
    if (inp.value) run();
  });


  // Exercicis: foto o vídeo des del mòbil (càmera o galeria) amb vista prèvia
  var mform = document.querySelector('form[data-media-form]');
  if (mform) {
    var inputs = Array.prototype.slice.call(mform.querySelectorAll('[data-media-input]'));
    var prev = mform.querySelector('[data-media-preview]'), box = mform.querySelector('[data-media-preview-box]');
    var info = mform.querySelector('[data-media-preview-info]'), errEl = mform.querySelector('[data-media-error]');
    var maxBytes = parseInt(mform.getAttribute('data-max-bytes'), 10) || 0;
    var human = function (b) { return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.0', '') + ' MB' : Math.round(b / 1024) + ' KB'; };
    var showErr = function (m) { errEl.textContent = m || ''; errEl.hidden = !m; };
    var clearAll = function () {
      inputs.forEach(function (i) { i.value = ''; i.disabled = false; });
      prev.hidden = true; box.innerHTML = ''; showErr('');
    };
    var setFile = function (input, file) {
      try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; return true; } catch (e) { return false; }
    };
    var render = function (input) {
      var f = input.files && input.files[0];
      if (!f) { return; }
      box.innerHTML = '';
      var url = URL.createObjectURL(f);
      var el = document.createElement(f.type.indexOf('video') === 0 ? 'video' : 'img');
      el.src = url; if (el.tagName === 'VIDEO') { el.controls = true; el.playsInline = true; el.preload = 'metadata'; }
      box.appendChild(el);
      info.textContent = (f.type.indexOf('video') === 0 ? 'Vídeo' : 'Foto') + ' · ' + human(f.size);
      prev.hidden = false;
      if (maxBytes && f.size > maxBytes) {
        showErr('Aquest fitxer fa ' + human(f.size) + ' i el servidor només accepta fins a ' + human(maxBytes) + '. Prova amb un vídeo més curt o un enllaç de YouTube.');
      } else { showErr(''); }
    };
    // Redueix les fotos grans (les del mòbil fan diversos MB) a 1600 px en JPG
    var shrink = function (file, done) {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 900 * 1024 || !window.createImageBitmap) { done(file); return; }
      createImageBitmap(file).then(function (bmp) {
        var max = 1600, sc = Math.min(1, max / Math.max(bmp.width, bmp.height));
        var c = document.createElement('canvas'); c.width = Math.round(bmp.width * sc); c.height = Math.round(bmp.height * sc);
        c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
        c.toBlob(function (blob) {
          if (!blob || blob.size >= file.size) { done(file); return; }
          done(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
        }, 'image/jpeg', 0.85);
      }).catch(function () { done(file); });
    };
    inputs.forEach(function (inp) {
      inp.addEventListener('change', function () {
        var f = inp.files && inp.files[0];
        // només un dels tres camps s'envia
        inputs.forEach(function (o) { if (o !== inp) { o.value = ''; o.disabled = !!f; } });
        if (!f) { clearAll(); return; }
        var rm = mform.querySelector('[data-remove-media]'); if (rm) rm.checked = false;
        shrink(f, function (nf) { if (nf !== f) setFile(inp, nf); render(inp); });
      });
    });
    mform.querySelector('[data-media-clear]').addEventListener('click', clearAll);
    mform.addEventListener('submit', function (ev) {
      var f = inputs.map(function (i) { return i.files && i.files[0]; }).filter(Boolean)[0];
      if (f && maxBytes && f.size > maxBytes) { ev.preventDefault(); showErr(errEl.textContent || 'El fitxer és massa gran.'); errEl.scrollIntoView({ block: 'center' }); return; }
      inputs.forEach(function (i) { if (!(i.files && i.files[0])) i.disabled = true; });
      var b = mform.querySelector('[data-media-submit]'); if (b && f) { b.disabled = true; b.lastChild.textContent = ' Pujant…'; }
    });
  }

  // Formulari d'usuari: camps segons el rol
  var rolePanels = document.querySelectorAll('[data-role-panel]');
  document.querySelectorAll('input[data-role]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (!r.checked) return;
      rolePanels.forEach(function (p) { p.hidden = p.getAttribute('data-role-panel') !== r.value; });
    });
  });

  // Esdeveniment: llista de jugadores només si es tria "Només unes jugadores"
  var whoList = document.getElementById('who-list');
  var whoTeams = document.getElementById('who-teams');
  if (whoList) {
    var picks = Array.prototype.slice.call(whoList.querySelectorAll('input[data-pick]'));
    var setPick = function (cb, on) { if (cb.checked !== on) { cb.checked = on; cb.dispatchEvent(new Event('change', { bubbles: true })); } };
    // Passa dels equips marcats a la llista de les seves jugadores (per poder-ne treure alguna)
    var fillFromTeams = function () {
      var teamIds = whoTeams ? Array.prototype.slice.call(whoTeams.querySelectorAll('input[name="teams[]"]:checked')).map(function (c) { return c.value; }) : [];
      if (!teamIds.length) return false;
      picks.forEach(function (cb) {
        var mine = (cb.getAttribute('data-teams') || '').split(',');
        setPick(cb, teamIds.some(function (t) { return mine.indexOf(t) !== -1; }));
      });
      return true;
    };
    document.querySelectorAll('input[data-who]').forEach(function (r) {
      r.addEventListener('change', function () {
        if (!r.checked) return;
        whoList.hidden = r.value !== 'llista';
        if (whoTeams) whoTeams.hidden = r.value === 'llista';
        if (r.value === 'llista' && !picks.some(function (c) { return c.checked; })) fillFromTeams();
      });
    });
    var custom = document.querySelector('[data-who-custom]');
    if (custom) custom.addEventListener('click', function () {
      var radio = document.querySelector('input[data-who][value="llista"]');
      if (!fillFromTeams()) { alertMsg('Primer marca algun equip.'); return; }
      radio.checked = true;
      whoList.hidden = false; if (whoTeams) whoTeams.hidden = true;
      whoList.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    // Sincronia equips ↔ jugadores: un equip queda marcat si totes les seves jugadores ho estan
    var teamBoxes = whoTeams ? Array.prototype.slice.call(whoTeams.querySelectorAll('input[name="teams[]"]')) : [];
    var syncing = false;
    var playersOf = function (tid) { return picks.filter(function (cb) { return (cb.getAttribute('data-teams') || '').split(',').indexOf(tid) !== -1; }); };
    var syncTeams = function () {
      teamBoxes.forEach(function (tb) {
        var ps = playersOf(tb.value);
        var on = ps.length > 0 && ps.every(function (c) { return c.checked; });
        if (tb.checked !== on) { tb.checked = on; var row = tb.closest('.team-check'); if (row) row.classList.toggle('is-on', on); }
      });
    };
    picks.forEach(function (cb) { cb.addEventListener('change', function () { if (!syncing) syncTeams(); }); });
    teamBoxes.forEach(function (tb) {
      tb.addEventListener('change', function () {
        // Si ja s'està treballant amb la llista, marcar/desmarcar un equip hi afegeix o en treu les seves jugadores
        if (!picks.some(function (c) { return c.checked; }) && tb.checked) return;
        syncing = true;
        playersOf(tb.value).forEach(function (c) { setPick(c, tb.checked); });
        syncing = false; syncTeams();
      });
    });
    var pa = document.querySelector('[data-pick-all]'), pn = document.querySelector('[data-pick-none]');
    if (pa) pa.addEventListener('click', function () { syncing = true; picks.forEach(function (c) { setPick(c, true); }); syncing = false; syncTeams(); });
    if (pn) pn.addEventListener('click', function () { syncing = true; picks.forEach(function (c) { setPick(c, false); }); syncing = false; syncTeams(); });
  }

  // Mòbil: cercador desplegable
  var st = document.querySelector('[data-search-toggle]');
  if (st) st.addEventListener('click', function () {
    var bar = st.closest('.topbar');
    bar.classList.toggle('search-open');
    if (bar.classList.contains('search-open')) { var i = bar.querySelector('.search input'); if (i) i.focus(); }
  });

  // Mòbil: tocar un dia del mes porta a la seva llista (si n'hi ha) en lloc d'obrir la vista de dia
  document.querySelectorAll('.cal-daynum[data-day]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      if (window.matchMedia('(max-width: 760px)').matches) {
        var target = document.getElementById('dia-' + a.getAttribute('data-day'));
        if (target) { ev.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
      }
    });
  });

  // Assistent IA: les idees omplen el quadre de text
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-ai-example]');
    if (!b) return;
    var ta = document.querySelector('.ai-compose textarea');
    if (ta) { ta.value = b.getAttribute('data-ai-example'); ta.focus(); }
  });
  // Assistent IA: pas 1 (tria fitxers) i pas 2 (proposta), amb el progrés a la vista
  document.addEventListener('submit', function (ev) {
    var form = ev.target.closest && ev.target.closest('form[data-ai-ask]');
    if (!form) return;
    ev.preventDefault();
    if (form.classList.contains('is-busy')) return;
    var list = document.querySelector('[data-ai-list]');
    var progress = document.querySelector('[data-ai-progress]');
    if (!progress || form.closest('.ai-item')) {
      progress = document.createElement('div'); progress.className = 'ai-progress';
      form.after(progress);
    }
    var btns = form.querySelectorAll('button'); var csrf = form.querySelector('[name=_csrf]').value;
    var busy = function (on) { form.classList.toggle('is-busy', on); btns.forEach(function (b) { b.disabled = on; }); };
    var say = function (html, cls) { progress.hidden = false; progress.className = 'ai-progress' + (cls ? ' ' + cls : ''); progress.innerHTML = html; };
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var post = function (url, body) {
      return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { throw new Error('El servidor no ha respost bé (' + r.status + '). Torna-ho a provar.'); }); })
        .then(function (d) { if (!d.ok) throw new Error(d.error || 'Error desconegut'); return d; });
    };
    busy(true);
    say('<span class="ai-spinner"></span> L\'assistent està llegint la petició…');
    var base = form.getAttribute('action');
    post(base, new FormData(form)).then(function (d) {
      if (d.question) { say(esc(d.question), 'is-question'); busy(false); return; }
      say('<span class="ai-spinner"></span> Escrivint la proposta… <span class="muted small">(revisant ' + d.files.length + ' fitxer' + (d.files.length === 1 ? '' : 's') + ', pot trigar un minut)</span>');
      var fd = new FormData(); fd.append('_csrf', csrf);
      return post(base.replace(/\/peticio$/, '/' + d.id + '/proposa'), fd).then(function (r) {
        var tmp = document.createElement('div'); tmp.innerHTML = r.html;
        var card = tmp.firstElementChild;
        if (list && card) { list.prepend(card); card.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        var empty = document.querySelector('[data-ai-empty]'); if (empty) empty.remove();
        var old = form.closest('.ai-item'); if (old) old.remove();
        progress.hidden = true; form.reset(); busy(false);
      });
    }).catch(function (err) { say(esc(err.message), 'is-error'); busy(false); });
  });

  // Els missatges d'èxit desapareixen sols
  setTimeout(function () {
    document.querySelectorAll('.alert-success').forEach(function (a) { a.remove(); });
  }, 6000);
})();
