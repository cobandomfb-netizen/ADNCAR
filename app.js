/* ADNCAR - Interacciones cliente (sin dependencias) */
(function () {
  'use strict';
  var ADATA = window.ADATA || {};

  /* ---------- utilidades ---------- */
  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function normalize(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  var marcas = ADATA.marcas || {};

  /* ---------- modal overlay ---------- */
  function openModal(m) { if (m) m.hidden = false; }
  function closeModal(m) { if (m) m.hidden = true; }
  $$('.modal-overlay').forEach(function (ov) {
    ov.addEventListener('click', function (e) { if (e.target === ov) closeModal(ov); });
  });
  $$('[data-close-modal]').forEach(function (b) {
    b.addEventListener('click', function () { closeModal(b.closest('.modal-overlay')); });
  });

  /* ---------- menú responsive ---------- */
  var navToggle = $('#navToggle');
  var appNav = $('#appNav');
  if (navToggle && appNav) {
    navToggle.addEventListener('click', function () { appNav.classList.toggle('open'); });
  }

  /* ---------- subir logo ---------- */
  var uploadModal = $('#uploadModal');
  $$('[data-upload-logo]').forEach(function (b) {
    b.addEventListener('click', function () { openModal(uploadModal); });
  });

  /* ---------- alerta auto-cierre ---------- */
  var flash = $('#flash');
  if (flash) {
    setTimeout(function () {
      flash.style.transition = 'opacity .5s';
      flash.style.opacity = '0';
      setTimeout(function () { flash.remove(); }, 600);
    }, 4000);
  }

  /* ---------- autocompletado genérico ---------- */
  function initAutocomplete(input, listEl, hidden, items, fields, onPick, minChars) {
    minChars = minChars || 3;
    function render() {
      var q = normalize(input.value.trim());
      listEl.innerHTML = '';
      if (q.length < minChars) {
        var hi = document.createElement('div');
        hi.className = 'ac-hint';
        hi.textContent = 'Escribe al menos ' + minChars + ' caracteres para buscar.';
        listEl.appendChild(hi);
        listEl.classList.add('show');
        return;
      }
      var matches = items.filter(function (it) {
        return fields.some(function (f) { return normalize(it[f] || '').indexOf(q) !== -1; });
      }).slice(0, 10);
      if (!matches.length) {
        var em = document.createElement('div');
        em.className = 'ac-empty';
        em.textContent = 'Sin coincidencias.';
        listEl.appendChild(em);
      }
      matches.forEach(function (it) {
        var d = document.createElement('div');
        d.className = 'ac-item';
        var label = it[fields[0]];
        var sub = (fields.length > 1 ? it[fields[1]] : '') || '';
        d.innerHTML = esc(label) + (sub ? ' <small>' + esc(sub) + '</small>' : '');
        d.addEventListener('mousedown', function (e) {
          e.preventDefault();
          input.value = label;
          hidden.value = String(it.id);
          input.dataset.selected = String(it.id);
          listEl.classList.remove('show');
          if (onPick) onPick(it);
        });
        listEl.appendChild(d);
      });
      listEl.classList.add('show');
    }
    input.addEventListener('focus', render);
    input.addEventListener('input', render);
    document.addEventListener('click', function (e) {
      if (!input.contains(e.target) && !listEl.contains(e.target)) listEl.classList.remove('show');
    });
  }

  /* ---------- selects dependientes marca -> modelo ---------- */
  function fillModelos(sel, modeloSel, selected) {
    modeloSel.innerHTML = '<option value="">Selecciona…</option>';
    (marcas[sel.value] || []).forEach(function (mo) {
      var o = document.createElement('option');
      o.value = mo; o.textContent = mo;
      if (selected && mo === selected) o.selected = true;
      modeloSel.appendChild(o);
    });
  }

  /* ================= CLIENTES ================= */
  var clienteModal = $('#clienteModal');
  if (clienteModal) {
    var marcaSel = $('#c_marca');
    var modelSel = $('#c_modelo');
    var ph = document.createElement('option');
    ph.value = ''; ph.textContent = 'Selecciona marca…';
    marcaSel.appendChild(ph);
    Object.keys(marcas).sort().forEach(function (m) {
      var o = document.createElement('option');
      o.value = m; o.textContent = m;
      marcaSel.appendChild(o);
    });
    marcaSel.addEventListener('change', function () { fillModelos(marcaSel, modelSel, null); });

    function resetForm(cliente, veh) {
      $('#clienteModalTitle').textContent = cliente ? 'Editar Cliente' : 'Crear Cliente';
      $('#clienteAction').value = cliente ? 'edit_client' : 'create_client';
      $('#clienteId').value = cliente ? cliente.id : '';
      $('#c_documento').value = (cliente && cliente.documento) || '';
      $('#c_nombre').value = (cliente && cliente.nombre) || '';
      $('#c_telefono').value = (cliente && cliente.telefono) || '';
      marcaSel.value = (veh && veh.marca) || '';
      fillModelos(marcaSel, modelSel, veh && veh.modelo);
      $('#c_placa').value = (veh && veh.placa) || '';
    }

    $('#btnNuevoCliente').addEventListener('click', function () {
      resetForm(null, null);
      openModal(clienteModal);
    });

    /* editar con todos los autos del cliente si hay varios */
    var editState = {};
    $$('[data-edit-cliente]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = parseInt(b.getAttribute('data-edit-cliente'), 10);
        var cli = ADATA.clientes.find(function (c) { return c.id === id; });
        if (!cli) return;
        var rel = ADATA.relaciones.filter(function (r) { return r.id_cliente === id; });
        var veh = null;
        if (rel.length) {
          var vehs = ADATA.vehiculos.filter(function (v) {
            return rel.some(function (r) { return r.id_vehiculo === v.id; });
          });
          veh = vehs[0] || null;
        }
        editState.id = id;
        resetForm(cli, veh);
        openModal(clienteModal);
      });
    });

    /* validación de patrón antes de enviar */
    $('#clienteForm').addEventListener('submit', function (e) {
      var doc = $('#c_documento').value.trim();
      var placa = $('#c_placa').value.trim();
      if (doc && !/^[A-Za-z0-9]{1,11}$/.test(doc)) { e.preventDefault(); alert('Documento: 11 caracteres, solo letras y números.'); return; }
      if (!/^[A-Za-z0-9]{1,6}$/.test(placa)) { e.preventDefault(); alert('Placa: 6 caracteres, solo letras y números.'); return; }
    });
  }

  /* ---------- historial modal ---------- */
  var historialModal = $('#historialModal');
  if (historialModal) {
    $$('[data-historial]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = parseInt(b.getAttribute('data-historial'), 10);
        var cli = ADATA.clientes.find(function (c) { return c.id === id; });
        document.getElementById('historialTitle').textContent = 'Historial · ' + (cli ? cli.nombre : 'Cliente');
        var tbody = document.querySelector('#historialTable tbody');
        tbody.innerHTML = '';
        var isAdmin = !!ADATA.is_admin;
        var visits = ADATA.visitas.filter(function (v) { return v.id_cliente === id; });
        if (!visits.length) {
          tbody.innerHTML = '<tr><td colspan="' + (isAdmin ? 5 : 3) + '" class="empty">Sin visitas registradas.</td></tr>';
        } else {
          visits.sort(function (a, b) { return String(b.fecha).localeCompare(String(a.fecha)); });
          visits.forEach(function (v) {
            var veh = ADATA.vehiculos.find(function (x) { return x.id === v.id_vehiculo; });
            var tr = document.createElement('tr');
            tr.innerHTML = '<td>' + esc(v.fecha) + '</td>' +
              '<td>' + esc(veh ? veh.marca + ' ' + veh.modelo + ' · ' + veh.placa : '—') + '</td>' +
              '<td class="cell-truncate">' + esc(v.atencion) + '</td>' +
              (isAdmin
                ? '<td>' + esc(v.monto || '') + '</td>' +
                  '<td class="row-actions">' +
                    '<a class="btn btn-sm" href="pdf_visita.php?id=' + v.id + '" target="_blank">PDF</a>' +
                  '</td>'
                : '');
            tbody.appendChild(tr);
          });
        }
        openModal(historialModal);
      });
    });
  }

  /* ================= VISITAS ================= */
  var visitaModal = $('#visitaModal');
  if (visitaModal) {
    var vCliente = $('#v_cliente');
    var clienteHidden = $('#v_cliente_hidden');
    var clienteList = $('#v_cliente_list');
    var vehiculoSel = $('#v_vehiculo');
    var clientes = ADATA.clientes || [];

    function fillVehiculosSelect(cliId) {
      vehiculoSel.innerHTML = '';
      var vehs = (ADATA.clientes_vehiculos || {})[String(cliId)] || [];
      if (!vehs.length) {
        var o0 = document.createElement('option');
        o0.value = '';
        o0.textContent = 'Este cliente no tiene vehículos registrados.';
        vehiculoSel.appendChild(o0);
        vehiculoSel.disabled = true;
        vehiculoSel.value = '';
        return;
      }
      vehs.forEach(function (v, i) {
        var o = document.createElement('option');
        o.value = String(v.id);
        o.textContent = v.marca + ' ' + v.modelo + ' · ' + v.placa;
        if (i === 0) o.selected = true;
        vehiculoSel.appendChild(o);
      });
      vehiculoSel.disabled = false;
    }

    function blankVisitaFields() {
      vCliente.value = '';
      clienteHidden.value = '';
      vCliente.dataset.selected = '';
      vehiculoSel.disabled = true;
      vehiculoSel.innerHTML = '<option value="">Selecciona primero un cliente…</option>';
    }

    /* Autocompletado de clientes: últimos 15 + búsqueda (mínimo 3 letras). */
    function renderClienteList() {
      var q = normalize(vCliente.value.trim());
      var items, ver = null;
      if (q.length >= 3) {
        items = clientes.filter(function (c) {
          return normalize(c.nombre).indexOf(q) !== -1 || normalize(c.documento || '').indexOf(q) !== -1;
        });
        ver = 'Resultados para "' + vCliente.value.trim() + '"';
      } else if (q.length === 0) {
        items = clientes.slice(-15).reverse();
        ver = 'Mostrando los últimos 15 clientes registrados.';
      } else {
        items = [];
        ver = 'Escribe mínimo 3 letras para buscar.';
      }
      clienteList.innerHTML = '';
      var hint = $('#v_cliente_hint');
      if (hint) hint.textContent = ver || '';
      if (!items.length) {
        var em = document.createElement('div');
        em.className = 'ac-empty';
        em.textContent = 'Sin coincidencias.';
        clienteList.appendChild(em);
      }
      items.forEach(function (c) {
        var d = document.createElement('div');
        d.className = 'ac-item';
        d.innerHTML = esc(c.nombre) + ' <small>' + esc(c.telefono || '—') + '</small>';
        d.addEventListener('mousedown', function (e) {
          e.preventDefault();
          vCliente.value = c.nombre;
          clienteHidden.value = String(c.id);
          vCliente.dataset.selected = String(c.id);
          clienteList.classList.remove('show');
          fillVehiculosSelect(c.id);
        });
        clienteList.appendChild(d);
      });
      clienteList.classList.add(clienteList.children.length ? 'show' : '');
    }

    vCliente.addEventListener('focus', renderClienteList);
    vCliente.addEventListener('input', renderClienteList);
    document.addEventListener('click', function (e) {
      if (!vCliente.contains(e.target) && !clienteList.contains(e.target)) clienteList.classList.remove('show');
    });

    $('#btnNuevaVisita').addEventListener('click', function () {
      document.getElementById('visitaModalTitle').textContent = 'Agregar Visita';
      document.getElementById('visitaAction').value = 'create_visita';
      document.getElementById('visitaId').value = '';
      $('#v_fecha').value = new Date().toISOString().slice(0, 10);
      blankVisitaFields();
      $('#v_atencion').value = '';
      $('#v_recomendaciones').value = '';
      if ($('#v_monto')) $('#v_monto').value = '';
      openModal(visitaModal);
    });

    $$('[data-edit-visita]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = parseInt(b.getAttribute('data-edit-visita'), 10);
        var v = ADATA.visitas.find(function (x) { return x.id === id; });
        if (!v) return;
        document.getElementById('visitaModalTitle').textContent = 'Editar Visita #' + id;
        document.getElementById('visitaAction').value = 'edit_visita';
        document.getElementById('visitaId').value = id;
        $('#v_fecha').value = v.fecha_iso || v.fecha;
        var cli = clientes.find(function (x) { return x.id === v.id_cliente; });
        vCliente.value = cli ? cli.nombre : '';
        clienteHidden.value = cli ? cli.id : '';
        vCliente.dataset.selected = cli ? cli.id : '';
        fillVehiculosSelect(v.id_cliente);
        if (vehiculoSel.querySelector('option[value="' + v.id_vehiculo + '"]')) {
          vehiculoSel.value = String(v.id_vehiculo);
        }
        $('#v_atencion').value = v.atencion;
        $('#v_recomendaciones').value = v.recomendaciones;
        if ($('#v_monto')) $('#v_monto').value = v.monto != null ? v.monto : '';
        openModal(visitaModal);
      });
    });

    /* validación monto */
    var montoIn = $('#v_monto');
    if (montoIn) {
      montoIn.addEventListener('input', function () {
        var val = montoIn.value.replace(/[^\d.]/g, '');
        var parts = val.split('.');
        if (parts.length > 2) val = parts[0] + '.' + parts.slice(1).join('');
        var intPart = val.split('.')[0];
        if (intPart.length > 6) val = intPart.slice(0, 6) + (val.indexOf('.') >= 0 ? val.slice(val.indexOf('.')) : '');
        montoIn.value = val;
      });
    }
    $('#visitaForm').addEventListener('submit', function (e) {
      if (!clienteHidden.value) { e.preventDefault(); alert('Selecciona un cliente de la lista.'); return; }
      if (!vehiculoSel.value) { e.preventDefault(); alert('Selecciona el auto del cliente.'); return; }
    });
  }

  /* ================= WHATSAPP / PDF (desde el listado) ================= */
  function adncarVisitaById(id) {
    return (ADATA.visitas || []).find(function (v) { return v.id === id; });
  }
  function adncarOpenWhatsapp(texto, telefono) {
    var isMobile = /Android|iPhone|iPad|iPod|Opera Mini|Mobile/i.test(navigator.userAgent);
    var phone = String(telefono || '').replace(/\D/g, '');
    var query = 'text=' + encodeURIComponent(texto) + (phone ? '&phone=' + encodeURIComponent(phone) : '');

    if (isMobile) {
      window.location.href = 'https://api.whatsapp.com/send?' + query;
      return;
    }

    // Escritorio: intenta abrir WhatsApp Desktop (protocolo whatsapp://).
    // Si no está instalado o no responde en 1.8s, abre WhatsApp Web como respaldo.
    var opened = false;
    var onBlur = function () { opened = true; cleanup(); };
    var onVis = function () { if (document.hidden) { opened = true; cleanup(); } };
    function cleanup() {
      window.removeEventListener('blur', onBlur);
      document.removeEventListener('visibilitychange', onVis);
    }
    window.addEventListener('blur', onBlur);
    document.addEventListener('visibilitychange', onVis);

    window.location.href = 'whatsapp://send?' + query;

    setTimeout(function () {
      cleanup();
      if (!opened && !document.hidden) {
        window.open('https://web.whatsapp.com/send?' + query, '_blank');
      }
    }, 1800);
  }
  function adncarDownloadPdf(id) {
    var a = document.createElement('a');
    a.href = 'pdf_visita.php?id=' + id + '&download=1';
    a.download = 'Visita_' + id + '.pdf';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
  }
  function adncarCompartirWhatsapp(id) {
    var vis = adncarVisitaById(id);
    if (!vis) return;
    var cli = (ADATA.clientes || []).find(function (c) { return c.id === vis.id_cliente; });
    var veh = (ADATA.vehiculos || []).find(function (v) { return v.id === vis.id_vehiculo; });
    var auto = veh ? veh.marca + ' ' + veh.modelo + ' · ' + veh.placa : '';
    var brandPrefix = ADATA.business_name ? ADATA.business_name + ' · ' : '';
    var texto = '*' + brandPrefix + 'Visita #' + id + '*\n'
        + 'Fecha: ' + (vis.fecha || '') + '\n'
        + 'Auto: ' + auto + '\n'
        + 'Cliente: ' + (cli ? cli.nombre : '')
        + (vis.pdf_url ? '\n\nVer / Descargar PDF:\n' + vis.pdf_url : '');

    if (navigator.canShare && navigator.share) {
      fetch('pdf_visita.php?id=' + id + '&raw=1')
        .then(function (r) { return r.blob(); })
        .then(function (blob) {
          var file = new File([blob], 'Visita_' + id + '.pdf', { type: 'application/pdf' });
          if (!navigator.canShare({ files: [file] })) throw new Error('share-files-no');
          return navigator.share({ files: [file], title: 'Visita #' + id, text: texto });
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          adncarOpenWhatsapp(texto, cli ? cli.telefono : '');
        });
      return;
    }
    adncarOpenWhatsapp(texto, cli ? cli.telefono : '');
  }
  $$('[data-whatsapp]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      adncarCompartirWhatsapp(parseInt(btn.getAttribute('data-whatsapp'), 10));
    });
  });

  /* ================= USUARIOS ================= */
  var usuarioModal = $('#usuarioModal');
  if (usuarioModal) {
    var uForm = $('#usuarioForm');
    var btnNuevoUsuario = $('#btnNuevoUsuario');
    var uPass = $('#u_password');
    var uPassHint = $('#u_pass_hint');

    if (btnNuevoUsuario) {
      btnNuevoUsuario.addEventListener('click', function () {
        uForm.reset();
        $('#usuarioAction').value = 'create_user';
        $('#usuarioId').value = '';
        $('#usuarioModalTitle').textContent = 'Crear Usuario';
        uPass.required = true;
        uPass.placeholder = '';
        if (uPassHint) uPassHint.textContent = '(mín. 6 caracteres)';
        openModal(usuarioModal);
      });
    }

    $$('[data-edit-usuario]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = parseInt(btn.getAttribute('data-edit-usuario'), 10);
        var u = (ADATA.usuarios || []).find(function (x) { return x.id === id; });
        if (!u) return;
        $('#usuarioAction').value = 'edit_user';
        $('#usuarioId').value = String(id);
        $('#usuarioModalTitle').textContent = 'Editar Usuario';
        $('#u_usuario').value = u.usuario || '';
        $('#u_nombre').value = u.nombre || '';
        $('#u_rol').value = u.rol || 'mecanico';
        uPass.value = '';
        uPass.required = false;
        uPass.placeholder = 'Dejar vacío para mantener la actual';
        if (uPassHint) uPassHint.textContent = '(opcional al editar)';
        openModal(usuarioModal);
      });
    });
  }

  /* ================= MARCAS & MODELOS ================= */
  var brandModal = $('#brandModal');
  if (brandModal) {
    var bForm = $('#brandForm');
    var bModWrap = $('#b_modelos_wrap');
    var btnNuevaBrand = $('#btnNuevaBrand');

    if (btnNuevaBrand) {
      btnNuevaBrand.addEventListener('click', function () {
        bForm.reset();
        $('#brandAction').value = 'create_brand';
        $('#brandOld').value = '';
        $('#brandModalTitle').textContent = 'Nueva Marca';
        if (bModWrap) bModWrap.style.display = '';
        openModal(brandModal);
      });
    }

    $$('[data-rename-brand]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var name = btn.getAttribute('data-rename-brand') || '';
        bForm.reset();
        $('#brandAction').value = 'rename_brand';
        $('#brandOld').value = name;
        $('#b_marca').value = name;
        $('#brandModalTitle').textContent = 'Renombrar Marca';
        if (bModWrap) bModWrap.style.display = 'none';
        openModal(brandModal);
      });
    });
  }

  var marcaModal = $('#marcaModal');
  if (marcaModal) {
    var mForm = $('#marcaForm');
    var btnNuevaMarca = $('#btnNuevaMarca');

    function openNewModelModal(presetBrand) {
      mForm.reset();
      $('#marcaAction').value = 'create_model';
      $('#marcaId').value = '';
      $('#marcaModalTitle').textContent = 'Nuevo Modelo';
      if (presetBrand) $('#m_marca').value = presetBrand;
      openModal(marcaModal);
    }

    if (btnNuevaMarca) {
      btnNuevaMarca.addEventListener('click', function () { openNewModelModal(''); });
    }

    $$('[data-add-model-for]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openNewModelModal(btn.getAttribute('data-add-model-for') || '');
      });
    });

    $$('[data-edit-marca]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = parseInt(btn.getAttribute('data-edit-marca'), 10);
        var r = (ADATA.marcas_rows || []).find(function (x) { return x.id === id; });
        if (!r) return;
        $('#marcaAction').value = 'edit_model';
        $('#marcaId').value = String(id);
        $('#marcaModalTitle').textContent = 'Editar Modelo';
        $('#m_marca').value = r.marca || '';
        $('#m_modelo').value = r.modelo || '';
        openModal(marcaModal);
      });
    });

    var filtroMarcas = $('#filtroMarcas');
    if (filtroMarcas) {
      filtroMarcas.addEventListener('input', function () {
        var q = normalize(filtroMarcas.value.trim());
        $$('[data-marca-row]').forEach(function (tr) {
          var txt = normalize(tr.getAttribute('data-marca-row') || '');
          tr.style.display = (!q || txt.indexOf(q) !== -1) ? '' : 'none';
        });
      });
    }
  }

})();