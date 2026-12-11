/**
 * Stock rápido
 * @author josra
 */
(function ($) {
  'use strict';

  $(function () {
    var $root = $('#josrastock');
    if (!$root.length) {
      return;
    }

    var url = String($root.data('url'));
    var query = String($root.data('q') || '').toLowerCase();
    var STEP_DELAY = 700;

    function mode() {
      return $root.find('input[name=jst_mode]:checked').val() === 'add' ? 'add' : 'set';
    }

    function esc(s) {
      return String(s === null || s === undefined ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function ajaxUrl(action) {
      return url + '&jst_ajax=1&jst_action=' + action;
    }

    function failText(xhr) {
      if (!xhr || xhr.status === 0) {
        return 'Sin conexión con la tienda: no se ha guardado. Revisa la conexión y vuelve a intentarlo.';
      }
      if (xhr.status >= 500) {
        return 'La tienda ha dado un error interno (código ' + xhr.status + '): no se ha guardado.';
      }
      return 'La tienda no ha respondido bien (código ' + xhr.status + '). Puede que la sesión haya caducado: recarga la página.';
    }

    /* ---------------------------------------------------------------- */
    /* Campos de cantidad                                                */
    /* ---------------------------------------------------------------- */

    function resetInput($i) {
      if (mode() === 'set') {
        $i.val(String($i.data('current'))).attr('placeholder', '');
      } else {
        $i.val('').attr('placeholder', '+0');
      }
      $i.data('last', $i.val());
    }

    function setState($i, state, text) {
      var $box = $i.closest('.jst-qty');
      var $msg = $box.next('.jst-msg');
      $box.removeClass('has-success has-error jst-saving');
      if (state === 'ok') {
        $box.addClass('has-success');
      } else if (state === 'error') {
        $box.addClass('has-error');
      } else if (state === 'saving') {
        $box.addClass('jst-saving');
      }
      $msg.removeClass('text-success text-danger text-muted')
        .addClass(state === 'ok' ? 'text-success' : (state === 'error' ? 'text-danger' : 'text-muted'))
        .text(text || '');
    }

    function updateCurrent($row, value) {
      $row.find('.jst-current').first().text(value);
      $row.toggleClass('jst-out', value <= 0);
    }

    function save($i) {
      var val = $.trim(String($i.val()));
      var timer = $i.data('timer');
      if (timer) {
        clearTimeout(timer);
        $i.data('timer', null);
      }

      if (val === String($i.data('last'))) {
        return;
      }
      if (mode() === 'add' && (val === '' || val === '0' || val === '+0' || val === '-0')) {
        $i.val('');
        $i.data('last', '');
        return;
      }
      if (mode() === 'set' && val === '') {
        resetInput($i);
        setState($i, '', '');
        return;
      }
      if (val.charAt(0) === '+') {
        val = val.substr(1);
      }
      if (!/^-?\d{1,7}$/.test(val)) {
        setState($i, 'error', 'No se ha guardado: «' + val + '» no es un número entero.');
        return;
      }
      if (mode() === 'set' && parseInt(val, 10) < 0) {
        setState($i, 'error', 'No se ha guardado: al fijar, el stock no puede ser negativo.');
        return;
      }
      if ($i.data('busy')) {
        $i.data('pending', true);
        return;
      }

      var currentMode = mode();
      var $row = $i.closest('tr');
      $i.data('busy', true);
      setState($i, 'saving', 'Guardando…');

      $.ajax({
        url: ajaxUrl('save'),
        type: 'POST',
        dataType: 'json',
        cache: false,
        data: {
          jst_id: $i.data('id'),
          jst_ipa: $i.data('ipa'),
          jst_qty: val,
          jst_mode: currentMode
        }
      }).done(function (r) {
        if (!r || !r.ok) {
          setState($i, 'error', 'No se ha guardado: ' + ((r && r.error) ? r.error : 'respuesta vacía de la tienda.'));
          return;
        }
        $i.data('current', r.after);
        updateCurrent($row, r.after);
        if (r.total !== null && r.total !== undefined) {
          var $parent = $root.find('tr.jst-product[data-id="' + $i.data('id') + '"]');
          updateCurrent($parent, r.total);
        }
        if (currentMode === 'add') {
          if (mode() === 'add') {
            $i.val('');
          }
        } else if (mode() === 'set' && $.trim(String($i.val())) === val) {
          $i.val(String(r.after));
        }
        $i.data('last', $i.val());

        if (r.unchanged) {
          setState($i, 'ok', 'Sin cambios: ya tenía ' + r.after + '.');
        } else if (currentMode === 'add') {
          setState($i, 'ok', (r.delta > 0 ? '+' : '') + r.delta + ' → stock ' + r.after);
        } else {
          setState($i, 'ok', 'Guardado: ' + r.before + ' → ' + r.after);
        }
      }).fail(function (xhr) {
        setState($i, 'error', failText(xhr));
      }).always(function () {
        $i.data('busy', false);
        if ($i.data('pending')) {
          $i.data('pending', false);
          save($i);
        }
      });
    }

    function initInputs($scope) {
      $scope.find('.jst-input').each(function () {
        var $i = $(this);
        if ($i.data('last') === undefined) {
          $i.data('last', $i.val());
        }
      });
    }

    $root.on('change', '.jst-input', function () {
      save($(this));
    });

    $root.on('keydown', '.jst-input', function (e) {
      if (e.which === 13) {
        e.preventDefault();
        var $inputs = $root.find('.jst-input:visible');
        var $next = $inputs.eq($inputs.index(this) + 1);
        save($(this));
        if ($next.length) {
          $next.trigger('focus').trigger('select');
        } else {
          $(this).trigger('blur');
        }
      }
    });

    $root.on('focus', '.jst-input', function () {
      var input = this;
      setTimeout(function () {
        try {
          input.select();
        } catch (err) {
          // algunos móviles no dejan seleccionar
        }
      }, 0);
    });

    $root.on('click', '.jst-step', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var $i = $(this).closest('.jst-qty').find('.jst-input');
      var raw = $.trim(String($i.val())).replace(/^\+/, '');
      var n = /^-?\d+$/.test(raw) ? parseInt(raw, 10) : (mode() === 'set' ? parseInt($i.data('current'), 10) || 0 : 0);
      n += parseInt($(this).data('step'), 10);
      if (mode() === 'set' && n < 0) {
        n = 0;
      }
      $i.val(mode() === 'add' && n > 0 ? '+' + n : String(n));
      if ($i.data('timer')) {
        clearTimeout($i.data('timer'));
      }
      setState($i, '', 'Se guarda en un momento…');
      $i.data('timer', setTimeout(function () {
        save($i);
      }, STEP_DELAY));
    });

    /* ---------------------------------------------------------------- */
    /* Sumar / fijar                                                     */
    /* ---------------------------------------------------------------- */

    $root.on('change', 'input[name=jst_mode]', function () {
      $root.toggleClass('jst-mode-add', mode() === 'add');
      $root.find('.jst-input').each(function () {
        var $i = $(this);
        resetInput($i);
        setState($i, '', '');
      });
      $.ajax({ url: ajaxUrl('mode'), type: 'POST', dataType: 'json', data: { jst_mode: mode() } });
    });

    /* ---------------------------------------------------------------- */
    /* Combinaciones                                                     */
    /* ---------------------------------------------------------------- */

    function comboRow(id, c) {
      var hit = query !== '' && (String(c.reference).toLowerCase().indexOf(query) !== -1 || String(c.ean13).toLowerCase().indexOf(query) !== -1);
      var isAdd = mode() === 'add';
      return '<tr class="jst-combo' + (c.quantity <= 0 ? ' jst-out' : '') + (hit ? ' jst-hit' : '') + '" data-parent="' + id + '">'
        + '<td class="jst-col-img"></td>'
        + '<td class="jst-col-id" data-label="ID">' + c.id + '</td>'
        + '<td class="jst-col-name" data-label="Combinación"><i class="icon-level-up icon-rotate-90 text-muted"></i> ' + esc(c.label)
        + (c.default ? ' <span class="label label-info">Por defecto</span>' : '') + '</td>'
        + '<td class="jst-col-ref" data-label="Referencia / EAN">' + (c.reference ? '<span class="jst-ref">' + esc(c.reference) + '</span>' : '')
        + (c.ean13 ? '<br><small class="text-muted">' + esc(c.ean13) + '</small>' : '') + '</td>'
        + '<td class="hidden-xs"></td>'
        + '<td class="text-center jst-col-stock" data-label="Stock"><span class="badge jst-current">' + parseInt(c.quantity, 10) + '</span></td>'
        + '<td class="jst-col-input" data-label="Nuevo">'
        + '<div class="input-group jst-qty">'
        + '<span class="input-group-btn"><button type="button" class="btn btn-default jst-step" data-step="-1" tabindex="-1">&minus;</button></span>'
        + '<input type="text" class="form-control jst-input" inputmode="numeric" autocomplete="off"'
        + ' data-id="' + id + '" data-ipa="' + c.id + '" data-current="' + parseInt(c.quantity, 10) + '"'
        + ' value="' + (isAdd ? '' : parseInt(c.quantity, 10)) + '"' + (isAdd ? ' placeholder="+0"' : '') + '>'
        + '<span class="input-group-btn"><button type="button" class="btn btn-default jst-step" data-step="1" tabindex="-1">+</button></span>'
        + '</div><div class="jst-msg"></div></td>'
        + '</tr>';
    }

    function toggle($row, focus) {
      var id = $row.data('id');
      var $combos = $root.find('tr.jst-combo[data-parent="' + id + '"]');
      if ($combos.length) {
        var open = !$row.hasClass('jst-open');
        $combos.toggle(open);
        $row.toggleClass('jst-open', open);
        return;
      }
      if ($row.data('loading')) {
        return;
      }
      $row.data('loading', true);
      var $btn = $row.find('.jst-toggle');
      var $note = $row.find('.jst-combos-note');
      var noteText = $note.text();
      $note.text('Cargando…');

      $.ajax({
        url: ajaxUrl('combinations') + '&jst_id=' + encodeURIComponent(id),
        type: 'GET',
        dataType: 'json',
        cache: false
      }).done(function (r) {
        if (!r || !r.ok) {
          $note.addClass('text-danger').text((r && r.error) ? r.error : 'No se han podido cargar las combinaciones.');
          return;
        }
        $note.removeClass('text-danger').text(noteText);
        if (!r.rows.length) {
          $note.text('Sin combinaciones en esta tienda');
          return;
        }
        var html = '';
        for (var k = 0; k < r.rows.length; k++) {
          html += comboRow(id, r.rows[k]);
        }
        var $new = $(html);
        $row.after($new);
        $row.addClass('jst-open');
        initInputs($new);
        if (focus) {
          var $target = $new.filter('.jst-hit').first();
          if (!$target.length) {
            $target = $new.first();
          }
          $target.find('.jst-input').trigger('focus');
        }
      }).fail(function (xhr) {
        $note.addClass('text-danger').text(failText(xhr));
      }).always(function () {
        $row.data('loading', false);
        $btn.trigger('blur');
      });
    }

    $root.on('click', 'tr.jst-has-combos', function (e) {
      if ($(e.target).closest('input, a, select, .jst-qty').length) {
        return;
      }
      toggle($(this), false);
    });

    /* ---------------------------------------------------------------- */
    /* Arranque                                                          */
    /* ---------------------------------------------------------------- */

    initInputs($root);

    var $products = $root.find('tr.jst-product');
    var onlyOne = $products.length === 1;

    // Si la búsqueda ha dado con una combinación, se despliega su producto
    $products.filter('[data-autoexpand="1"]').each(function (idx) {
      toggle($(this), onlyOne || idx === 0);
    });

    // Un solo resultado (lectura de un código de barras): directo al campo
    if (onlyOne && query !== '') {
      var $p = $products.first();
      if ($p.hasClass('jst-has-combos')) {
        if (String($p.data('autoexpand')) !== '1') {
          toggle($p, true);
        }
      } else {
        $p.find('.jst-input').trigger('focus');
      }
    }

    // Aviso si se sale con un guardado en marcha
    $(window).on('beforeunload', function () {
      var busy = false;
      $root.find('.jst-input').each(function () {
        if ($(this).data('busy') || $(this).data('timer')) {
          busy = true;
        }
      });
      if (busy) {
        return 'Hay cambios de stock guardándose todavía.';
      }
      return undefined;
    });
  });
})(jQuery);
