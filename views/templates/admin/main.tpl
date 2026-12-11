{*
 * Stock rápido
 * @author josra
 *}
<link rel="stylesheet" href="{$jst.module_url|escape:'html':'UTF-8'}views/css/josrastock.css?v={$jst.version|escape:'html':'UTF-8'}">

<div id="josrastock"
     class="josrastock{if $jst.mode == 'add'} jst-mode-add{/if}"
     data-url="{$jst.base_url|escape:'html':'UTF-8'}"
     data-q="{$jst.filters.q|escape:'html':'UTF-8'}"
     data-results="{$jst.list.total}">

  <ul class="nav nav-tabs" role="tablist">
    <li class="{if $jst.tab == 'stock'}active{/if}">
      <a href="{$jst.base_url|escape:'html':'UTF-8'}"><i class="icon-cubes"></i> {l s='Stock' mod='josrastock'}</a>
    </li>
    <li class="{if $jst.tab == 'history'}active{/if}">
      <a href="{$jst.base_url|escape:'html':'UTF-8'}&amp;jst_tab=history"><i class="icon-time"></i> {l s='Historial' mod='josrastock'}</a>
    </li>
    <li>
      <a href="#jst-help" data-toggle="tab"><i class="icon-question-circle"></i> {l s='Ayuda' mod='josrastock'}</a>
    </li>
  </ul>

  <div class="tab-content panel jst-tab-content">

    {if $jst.tab == 'stock'}
    <div class="tab-pane active" id="jst-stock">

      {if !$jst.stock_management}
        <div class="alert alert-warning">
          {l s='La gestión de stock está desactivada en Parámetros de la tienda > Configuración de productos. Los cambios se guardan, pero la tienda no los tiene en cuenta al vender.' mod='josrastock'}
        </div>
      {/if}

      {if !$jst.target.ok}
        <div class="alert alert-warning">{$jst.target.error|escape:'html':'UTF-8'}</div>
      {else}

        {if $jst.target.label}
          <p class="jst-target"><i class="icon-home"></i> {l s='Estás cambiando el stock de:' mod='josrastock'} <strong>{$jst.target.label|escape:'html':'UTF-8'}</strong></p>
        {/if}

        <form method="get" action="{$jst.base_url|escape:'html':'UTF-8'}" class="form-inline jst-filters">
          <input type="hidden" name="controller" value="AdminModules">
          <input type="hidden" name="configure" value="{$jst.module_name|escape:'html':'UTF-8'}">
          <input type="hidden" name="token" value="{$jst.token|escape:'html':'UTF-8'}">

          <div class="form-group jst-search">
            <div class="input-group">
              <span class="input-group-addon"><i class="icon-search"></i></span>
              <input type="search" name="jst_q" class="form-control" value="{$jst.filters.q|escape:'html':'UTF-8'}"
                     placeholder="{l s='Referencia, EAN o nombre' mod='josrastock'}" autocomplete="off">
            </div>
          </div>

          <div class="form-group">
            <select name="jst_cat" class="form-control">
              <option value="0">{l s='Todas las categorías' mod='josrastock'}</option>
              {foreach $jst.categories as $cat}
                <option value="{$cat.id}"{if $cat.id == $jst.filters.cat} selected{/if}>{$cat.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>

          <div class="form-group">
            <select name="jst_sort" class="form-control">
              <option value="name"{if $jst.filters.sort == 'name'} selected{/if}>{l s='Ordenar por nombre' mod='josrastock'}</option>
              <option value="reference"{if $jst.filters.sort == 'reference'} selected{/if}>{l s='Ordenar por referencia' mod='josrastock'}</option>
              <option value="id_desc"{if $jst.filters.sort == 'id_desc'} selected{/if}>{l s='Más nuevos primero' mod='josrastock'}</option>
              <option value="stock_asc"{if $jst.filters.sort == 'stock_asc'} selected{/if}>{l s='Menos stock primero' mod='josrastock'}</option>
            </select>
          </div>

          <div class="form-group">
            <select name="jst_n" class="form-control">
              {foreach $jst.per_page_options as $n}
                <option value="{$n}"{if $n == $jst.filters.n} selected{/if}>{$n} {l s='por página' mod='josrastock'}</option>
              {/foreach}
            </select>
          </div>

          <div class="checkbox">
            <label><input type="checkbox" name="jst_out" value="1"{if $jst.filters.out} checked{/if}> {l s='Solo agotados' mod='josrastock'}</label>
          </div>
          <div class="checkbox">
            <label><input type="checkbox" name="jst_inactive" value="1"{if $jst.filters.inactive} checked{/if}> {l s='Incluir desactivados' mod='josrastock'}</label>
          </div>

          <button type="submit" class="btn btn-primary"><i class="icon-search"></i> {l s='Buscar' mod='josrastock'}</button>
          <a href="{$jst.base_url|escape:'html':'UTF-8'}" class="btn btn-default"><i class="icon-eraser"></i> {l s='Limpiar' mod='josrastock'}</a>
        </form>

        <div class="jst-mode form-group">
          <label class="control-label">{l s='Lo que escribes' mod='josrastock'}</label>
          <span class="switch prestashop-switch fixed-width-xl">
            <input type="radio" name="jst_mode" id="jst_mode_set" value="set"{if $jst.mode != 'add'} checked{/if}>
            <label for="jst_mode_set">{l s='Fija el stock' mod='josrastock'}</label>
            <input type="radio" name="jst_mode" id="jst_mode_add" value="add"{if $jst.mode == 'add'} checked{/if}>
            <label for="jst_mode_add">{l s='Se suma' mod='josrastock'}</label>
            <a class="slide-button btn"></a>
          </span>
          <p class="help-block jst-help-set">{l s='Recuento: lo que escribes pasa a ser el stock.' mod='josrastock'}</p>
          <p class="help-block jst-help-add">{l s='Recepción: lo que escribes se suma al stock actual (en negativo, se resta).' mod='josrastock'}</p>
        </div>

        <p class="jst-count">
          {if $jst.list.total == 1}
            {l s='1 producto' mod='josrastock'}
          {else}
            {$jst.list.total} {l s='productos' mod='josrastock'}
          {/if}
          {if $jst.list.pages > 1}
            · {l s='página' mod='josrastock'} {$jst.list.page} / {$jst.list.pages}
          {/if}
          · {l s='Se guarda solo al salir del campo o pulsar Intro.' mod='josrastock'}
        </p>

        {if $jst.list.rows}
        <div class="table-responsive-row clearfix">
          <table class="table jst-table">
            <thead>
              <tr>
                <th class="jst-col-img"></th>
                <th class="jst-col-id">ID</th>
                <th>{l s='Producto' mod='josrastock'}</th>
                <th>{l s='Referencia / EAN' mod='josrastock'}</th>
                <th class="hidden-xs">{l s='Categoría' mod='josrastock'}</th>
                <th class="text-center jst-col-stock">{l s='Stock' mod='josrastock'}</th>
                <th class="jst-col-input">
                  <span class="jst-help-set">{l s='Nuevo stock' mod='josrastock'}</span>
                  <span class="jst-help-add">{l s='Sumar' mod='josrastock'}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {foreach $jst.list.rows as $p}
              <tr class="jst-product{if $p.combos} jst-has-combos{/if}{if $p.quantity <= 0} jst-out{/if}{if !$p.active} jst-inactive{/if}"
                  data-id="{$p.id_product}"
                  data-combos="{$p.combos}"
                  data-autoexpand="{if $p.combo_hits}1{else}0{/if}">
                <td class="jst-col-img">
                  {if $p.image}<img src="{$p.image|escape:'html':'UTF-8'}" alt="" class="img-thumbnail" loading="lazy">{/if}
                </td>
                <td class="jst-col-id" data-label="ID">{$p.id_product}</td>
                <td class="jst-col-name" data-label="{l s='Producto' mod='josrastock'}">
                  <strong>{$p.name|escape:'html':'UTF-8'}</strong>
                  {if !$p.active} <span class="label label-default">{l s='Desactivado' mod='josrastock'}</span>{/if}
                  {if $p.combos}
                    <br><button type="button" class="btn btn-default btn-xs jst-toggle">
                      <i class="icon-caret-right"></i>
                      {if $p.combos == 1}{l s='1 combinación' mod='josrastock'}{else}{$p.combos} {l s='combinaciones' mod='josrastock'}{/if}
                    </button>
                  {/if}
                </td>
                <td class="jst-col-ref" data-label="{l s='Referencia / EAN' mod='josrastock'}">
                  {if $p.reference}<span class="jst-ref">{$p.reference|escape:'html':'UTF-8'}</span>{/if}
                  {if $p.ean13}<br><small class="text-muted">{$p.ean13|escape:'html':'UTF-8'}</small>{/if}
                </td>
                <td class="hidden-xs">{$p.category|escape:'html':'UTF-8'}</td>
                <td class="text-center jst-col-stock" data-label="{l s='Stock' mod='josrastock'}">
                  <span class="badge jst-current">{$p.quantity}</span>
                </td>
                <td class="jst-col-input" data-label="{if $p.combos}{l s='Stock' mod='josrastock'}{else}{l s='Nuevo' mod='josrastock'}{/if}">
                  {if $p.combos}
                    <span class="text-muted jst-combos-note">{l s='Por combinación' mod='josrastock'}</span>
                  {else}
                    <div class="input-group jst-qty">
                      <span class="input-group-btn"><button type="button" class="btn btn-default jst-step" data-step="-1" tabindex="-1">&minus;</button></span>
                      <input type="text" class="form-control jst-input" inputmode="numeric" autocomplete="off"
                             data-id="{$p.id_product}" data-ipa="0" data-current="{$p.quantity}"
                             value="{if $jst.mode != 'add'}{$p.quantity}{/if}"{if $jst.mode == 'add'} placeholder="+0"{/if}>
                      <span class="input-group-btn"><button type="button" class="btn btn-default jst-step" data-step="1" tabindex="-1">+</button></span>
                    </div>
                    <div class="jst-msg"></div>
                  {/if}
                </td>
              </tr>
              {/foreach}
            </tbody>
          </table>
        </div>

        {if $jst.list.pages > 1}
        <div class="text-center">
          <ul class="pagination">
            {if $jst.list.page > 1}
              <li><a href="{$jst.page_url|escape:'html':'UTF-8'}&amp;jst_page=1">&laquo;</a></li>
              <li><a href="{$jst.page_url|escape:'html':'UTF-8'}&amp;jst_page={$jst.list.page - 1}">&lsaquo;</a></li>
            {/if}
            {foreach $jst.pages as $pg}
              <li class="{if $pg == $jst.list.page}active{/if}"><a href="{$jst.page_url|escape:'html':'UTF-8'}&amp;jst_page={$pg}">{$pg}</a></li>
            {/foreach}
            {if $jst.list.page < $jst.list.pages}
              <li><a href="{$jst.page_url|escape:'html':'UTF-8'}&amp;jst_page={$jst.list.page + 1}">&rsaquo;</a></li>
              <li><a href="{$jst.page_url|escape:'html':'UTF-8'}&amp;jst_page={$jst.list.pages}">&raquo;</a></li>
            {/if}
          </ul>
        </div>
        {/if}

        {else}
          <div class="alert alert-info">{l s='No hay productos con estos filtros.' mod='josrastock'}</div>
        {/if}

      {/if}
    </div>
    {/if}

    {if $jst.tab == 'history'}
    <div class="tab-pane active" id="jst-history">
      <p class="text-muted">{l s='Últimos cambios de stock hechos desde este módulo (como mucho' mod='josrastock'} {$jst.history_limit}).</p>
      {if $jst.history}
      <div class="table-responsive-row clearfix">
        <table class="table jst-history">
          <thead>
            <tr>
              <th>{l s='Fecha' mod='josrastock'}</th>
              <th>{l s='Empleado' mod='josrastock'}</th>
              <th>{l s='Producto' mod='josrastock'}</th>
              <th>{l s='Referencia' mod='josrastock'}</th>
              <th>{l s='Operación' mod='josrastock'}</th>
              <th class="text-center">{l s='Antes' mod='josrastock'}</th>
              <th class="text-center">{l s='Después' mod='josrastock'}</th>
              {if $jst.multistore}<th>{l s='Tienda' mod='josrastock'}</th>{/if}
            </tr>
          </thead>
          <tbody>
            {foreach $jst.history as $h}
            <tr>
              <td data-label="{l s='Fecha' mod='josrastock'}">{$h.date|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Empleado' mod='josrastock'}">{$h.employee|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Producto' mod='josrastock'}">{$h.product|escape:'html':'UTF-8'} <small class="text-muted">#{$h.id_product}</small></td>
              <td data-label="{l s='Referencia' mod='josrastock'}">{$h.reference|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Operación' mod='josrastock'}">{$h.operation|escape:'html':'UTF-8'}{if $h.document} · {$h.document|escape:'html':'UTF-8'}{/if}</td>
              <td class="text-center" data-label="{l s='Antes' mod='josrastock'}">{$h.before}</td>
              <td class="text-center" data-label="{l s='Después' mod='josrastock'}"><strong>{$h.after}</strong></td>
              {if $jst.multistore}<td data-label="{l s='Tienda' mod='josrastock'}">{$h.shop|escape:'html':'UTF-8'}</td>{/if}
            </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
      {else}
        <div class="alert alert-info">{l s='Todavía no se ha cambiado ningún stock desde este módulo.' mod='josrastock'}</div>
      {/if}
    </div>
    {/if}

    <div class="tab-pane" id="jst-help">
      <h4>{l s='Cómo se usa' mod='josrastock'}</h4>
      <ul>
        <li>{l s='Busca por referencia, EAN o nombre (también encuentra las referencias y EAN de las combinaciones). Con un lector de códigos de barras basta con leer el código en el buscador.' mod='josrastock'}</li>
        <li>{l s='Los productos con combinaciones llevan el botón «N combinaciones»: pulsa en la fila para desplegarlas y meter el stock de cada una. El stock del producto es la suma y se actualiza solo.' mod='josrastock'}</li>
        <li>{l s='El stock se guarda solo al salir del campo o al pulsar Intro (que además salta al siguiente). Verde: guardado. Rojo: no se ha guardado, y debajo sale el motivo.' mod='josrastock'}</li>
        <li>{l s='«Fija el stock» es para recuentos: lo que escribes pasa a ser el stock. «Se suma» es para recepciones: lo que escribes se añade al stock actual; en negativo, se resta.' mod='josrastock'}</li>
        <li>{l s='Los botones − y + cambian la cantidad de uno en uno y se guardan solos al momento.' mod='josrastock'}</li>
        <li>{l s='Con varias tiendas: el stock que se cambia es el de la tienda elegida arriba en el selector de tiendas, o el del grupo si comparte stock. No se sincroniza nada entre tiendas.' mod='josrastock'}</li>
        <li>{l s='Cada cambio queda en la pestaña Historial (quién, cuándo, antes y después) y también como movimiento de stock nativo de PrestaShop.' mod='josrastock'}</li>
      </ul>
    </div>
  </div>
</div>

<script src="{$jst.module_url|escape:'html':'UTF-8'}views/js/josrastock.js?v={$jst.version|escape:'html':'UTF-8'}"></script>
