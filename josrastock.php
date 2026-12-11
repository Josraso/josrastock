<?php
/**
 * Stock rápido: introducir el stock de productos y combinaciones desde un
 * listado tipo catálogo, también desde el móvil.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosrastockUpdater.php';

class Josrastock extends Module
{
    /** Tamaños de página permitidos en el listado */
    protected $perPageOptions = array(20, 50, 100, 300);

    /** Máximo de entradas que se ven en el historial */
    const HISTORY_LIMIT = 300;

    public function __construct()
    {
        $this->name = 'josrastock';
        $this->tab = 'quick_bulk_update';
        $this->version = '1.0.0';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);

        parent::__construct();

        $this->displayName = $this->l('Stock rápido');
        $this->description = $this->l('Introduce el stock de productos y combinaciones desde un listado, sumando o fijando cantidades, también desde el móvil.');
        $this->confirmUninstall = $this->l('Se borrará el historial de cambios de stock de este módulo. El stock de los productos no se toca. ¿Seguro?');
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        return parent::install()
            && $this->installDb()
            && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'josrastock_log`');

        Configuration::deleteByName('JOSRASTOCK_UPD_TS');
        Configuration::deleteByName('JOSRASTOCK_UPD_INFO');
        Configuration::deleteByName('JOSRASTOCK_UPD_SU');
        Configuration::deleteByName('JOSRASTOCK_UPD_LT');

        return parent::uninstall();
    }

    /**
     * Tabla del registro. Se llama también al abrir la configuración, para que
     * el módulo se repare solo si se ha subido por FTP sin reinstalar.
     *
     * source y document quedan preparados para la futura recepción de mercancía
     * (source = 'reception', document = número de albarán del proveedor).
     */
    public function installDb()
    {
        return Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josrastock_log` (
                `id_josrastock_log` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_product` INT(10) UNSIGNED NOT NULL,
                `id_product_attribute` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `id_shop` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `id_shop_group` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `id_employee` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `employee` VARCHAR(128) NOT NULL DEFAULT \'\',
                `product_name` VARCHAR(255) NOT NULL DEFAULT \'\',
                `reference` VARCHAR(64) NOT NULL DEFAULT \'\',
                `operation` VARCHAR(8) NOT NULL DEFAULT \'set\',
                `source` VARCHAR(32) NOT NULL DEFAULT \'manual\',
                `document` VARCHAR(64) NOT NULL DEFAULT \'\',
                `quantity` INT(11) NOT NULL DEFAULT 0,
                `qty_before` INT(11) NOT NULL DEFAULT 0,
                `qty_after` INT(11) NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_josrastock_log`),
                KEY `product` (`id_product`, `id_product_attribute`),
                KEY `date_add` (`date_add`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
    }

    public function getUpdater()
    {
        return new JosrastockUpdater($this);
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* ------------------------------------------------------------------ */
    /* Configuración = pantalla de trabajo                                 */
    /* ------------------------------------------------------------------ */

    public function getContent()
    {
        $this->installDb();

        // Peticiones AJAX del listado: responden JSON y terminan aquí
        if (Tools::getValue('jst_ajax')) {
            $this->processAjax();
        }

        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        $content = $this->renderMain();

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $content
            : $output . $content . $panel;
    }

    /** URL completa de la configuración (en PS 8/9 una relativa da 404) */
    public function getBaseUrl()
    {
        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    /**
     * En qué stock se escribe según la tienda o grupo elegidos arriba.
     *
     * @return array ok, id_shop (int o null = el grupo, cuando comparte stock), label, error
     */
    protected function getStockTarget()
    {
        if (!Shop::isFeatureActive()) {
            return array('ok' => true, 'id_shop' => (int) $this->context->shop->id, 'label' => '', 'error' => '');
        }

        $context = Shop::getContext();
        if ($context == Shop::CONTEXT_SHOP) {
            $shop = $this->context->shop;
            $group = $shop->getGroup();
            $label = sprintf($this->l('Tienda «%s»'), $shop->name);
            if ($group && $group->share_stock) {
                $label .= ' ' . sprintf($this->l('(stock compartido con el grupo «%s»)'), $group->name);
            }

            return array('ok' => true, 'id_shop' => (int) $shop->id, 'label' => $label, 'error' => '');
        }

        if ($context == Shop::CONTEXT_GROUP) {
            $group = Shop::getContextShopGroup();
            if ($group && $group->share_stock) {
                return array(
                    'ok' => true,
                    'id_shop' => null,
                    'label' => sprintf($this->l('Grupo «%s» (stock compartido)'), $group->name),
                    'error' => '',
                );
            }

            return array(
                'ok' => false,
                'id_shop' => null,
                'label' => '',
                'error' => sprintf($this->l('El grupo «%s» no comparte el stock entre sus tiendas, así que no se sabe en cuál escribir. Elige una tienda concreta en el selector de tiendas de arriba.'), $group ? $group->name : ''),
            );
        }

        return array(
            'ok' => false,
            'id_shop' => null,
            'label' => '',
            'error' => $this->l('Estás en «Todas las tiendas» y cada tienda o grupo puede tener su propio stock. Elige arriba, en el selector de tiendas, la tienda (o el grupo que comparte stock) en la que quieres meter el stock.'),
        );
    }

    /** Tiendas del contexto actual, para las asociaciones de productos, combinaciones y categorías */
    protected function getShopIds()
    {
        $ids = array_map('intval', Shop::getContextListShopID());
        if (!$ids) {
            $ids = array((int) $this->context->shop->id);
        }

        return $ids;
    }

    /* ------------------------------------------------------------------ */
    /* Listado                                                             */
    /* ------------------------------------------------------------------ */

    protected function getFilters()
    {
        $perPage = (int) Tools::getValue('jst_n');
        if (!in_array($perPage, $this->perPageOptions)) {
            $perPage = 50;
        }
        $sort = (string) Tools::getValue('jst_sort');
        if (!in_array($sort, array('name', 'id_desc', 'stock_asc', 'reference'))) {
            $sort = 'name';
        }

        return array(
            'q' => trim((string) Tools::getValue('jst_q')),
            'cat' => (int) Tools::getValue('jst_cat'),
            'out' => (int) Tools::getValue('jst_out') ? 1 : 0,
            'inactive' => (int) Tools::getValue('jst_inactive') ? 1 : 0,
            'sort' => $sort,
            'n' => $perPage,
            'page' => max(1, (int) Tools::getValue('jst_page')),
        );
    }

    /**
     * Productos de la página actual.
     *
     * @return array rows, total
     */
    protected function getProducts(array $f, array $target)
    {
        $db = Db::getInstance();
        $idLang = (int) $this->context->language->id;
        $shopIds = implode(',', $this->getShopIds());
        $like = '';

        $from = ' FROM `' . _DB_PREFIX_ . 'product` p '
            . Shop::addSqlAssociation('product', 'p')
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = product_shop.`id_shop`)'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON (cl.`id_category` = product_shop.`id_category_default` AND cl.`id_lang` = ' . $idLang . ' AND cl.`id_shop` = product_shop.`id_shop`)'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'stock_available` sa ON (sa.`id_product` = p.`id_product` AND sa.`id_product_attribute` = 0 '
            . StockAvailable::addSqlShopRestriction(null, $target['id_shop'], 'sa') . ')';

        $where = ' WHERE 1 ';
        if ($f['q'] !== '') {
            $like = '%' . pSQL($f['q']) . '%';
            $conds = array(
                'pl.`name` LIKE \'' . $like . '\'',
                'p.`reference` LIKE \'' . $like . '\'',
                'p.`ean13` LIKE \'' . $like . '\'',
                'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute` pa2 WHERE pa2.`id_product` = p.`id_product` AND (pa2.`reference` LIKE \'' . $like . '\' OR pa2.`ean13` LIKE \'' . $like . '\'))',
            );
            if (ctype_digit($f['q'])) {
                $conds[] = 'p.`id_product` = ' . (int) $f['q'];
            }
            $where .= ' AND (' . implode(' OR ', $conds) . ')';
        }
        if ($f['cat']) {
            $where .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp WHERE cp.`id_product` = p.`id_product` AND cp.`id_category` = ' . (int) $f['cat'] . ')';
        }
        if ($f['out']) {
            $where .= ' AND IFNULL(sa.`quantity`, 0) <= 0';
        }
        if (!$f['inactive']) {
            $where .= ' AND product_shop.`active` = 1';
        }

        $total = (int) $db->getValue('SELECT COUNT(DISTINCT p.`id_product`)' . $from . $where);

        $orders = array(
            'name' => 'pl.`name` ASC, p.`id_product` ASC',
            'id_desc' => 'p.`id_product` DESC',
            'stock_asc' => 'IFNULL(sa.`quantity`, 0) ASC, pl.`name` ASC',
            'reference' => 'p.`reference` ASC, p.`id_product` ASC',
        );

        $pages = max(1, (int) ceil($total / $f['n']));
        $page = min($f['page'], $pages);

        $comboHits = '0';
        if ($like !== '') {
            $comboHits = '(SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_attribute` pa3 WHERE pa3.`id_product` = p.`id_product` AND (pa3.`reference` LIKE \'' . $like . '\' OR pa3.`ean13` LIKE \'' . $like . '\'))';
        }

        $rows = $db->executeS('
            SELECT p.`id_product`, p.`reference`, p.`ean13`, pl.`name`, cl.`name` AS category,
                product_shop.`active`, IFNULL(sa.`quantity`, 0) AS quantity,
                (SELECT COUNT(DISTINCT pa.`id_product_attribute`)
                    FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                    INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_shop` pas ON (pas.`id_product_attribute` = pa.`id_product_attribute` AND pas.`id_shop` IN (' . $shopIds . '))
                    WHERE pa.`id_product` = p.`id_product`) AS combos,
                ' . $comboHits . ' AS combo_hits'
            . $from . $where . '
            ORDER BY ' . $orders[$f['sort']] . '
            LIMIT ' . (int) (($page - 1) * $f['n']) . ', ' . (int) $f['n']);

        if (!is_array($rows)) {
            $rows = array();
        }

        $shopId = (int) $this->context->shop->id;
        foreach ($rows as &$row) {
            $row['id_product'] = (int) $row['id_product'];
            $row['quantity'] = (int) $row['quantity'];
            $row['combos'] = (int) $row['combos'];
            $row['combo_hits'] = (int) $row['combo_hits'];
            $row['image'] = $this->getThumbnail($row['id_product'], $shopId);
        }
        unset($row);

        return array('rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages);
    }

    /** Miniatura de la portada, como la del catálogo nativo */
    protected function getThumbnail($idProduct, $idShop)
    {
        $cover = Image::getCover($idProduct);
        if (!$cover || empty($cover['id_image'])) {
            return '';
        }
        $image = new Image((int) $cover['id_image']);
        $path = $image->getExistingImgPath();
        if (!$path) {
            return '';
        }
        $cacheName = 'product_mini_' . (int) $idProduct . '_' . (int) $idShop . '.jpg';
        if (!ImageManager::thumbnail(_PS_IMG_DIR_ . 'p/' . $path . '.jpg', $cacheName, 45, 'jpg', false)) {
            return '';
        }
        if (!file_exists(_PS_TMP_IMG_DIR_ . $cacheName)) {
            return '';
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . 'img/tmp/' . $cacheName;
    }

    protected function getCategoryOptions()
    {
        $idLang = (int) $this->context->language->id;
        $shopIds = $this->getShopIds();
        $idShop = (int) reset($shopIds);

        $rows = Db::getInstance()->executeS('
            SELECT c.`id_category`, c.`level_depth`, cl.`name`
            FROM `' . _DB_PREFIX_ . 'category` c
            INNER JOIN `' . _DB_PREFIX_ . 'category_shop` cs ON (cs.`id_category` = c.`id_category` AND cs.`id_shop` = ' . $idShop . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . ' AND cl.`id_shop` = ' . $idShop . ')
            WHERE c.`id_parent` > 0 AND c.`is_root_category` = 0
            ORDER BY c.`nleft` ASC');

        $options = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            $depth = max(0, (int) $row['level_depth'] - 2);
            $options[] = array(
                'id' => (int) $row['id_category'],
                'name' => str_repeat("\xC2\xA0\xC2\xA0\xC2\xA0", $depth) . $row['name'],
            );
        }

        return $options;
    }

    protected function getHistory()
    {
        $rows = Db::getInstance()->executeS('
            SELECT l.*, s.`name` AS shop_name, g.`name` AS group_name
            FROM `' . _DB_PREFIX_ . 'josrastock_log` l
            LEFT JOIN `' . _DB_PREFIX_ . 'shop` s ON (s.`id_shop` = l.`id_shop`)
            LEFT JOIN `' . _DB_PREFIX_ . 'shop_group` g ON (g.`id_shop_group` = l.`id_shop_group`)
            ORDER BY l.`id_josrastock_log` DESC
            LIMIT ' . (int) self::HISTORY_LIMIT);

        $out = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            $where = '';
            if ((int) $row['id_shop'] && $row['shop_name'] !== null) {
                $where = $row['shop_name'];
            } elseif ((int) $row['id_shop_group'] && $row['group_name'] !== null) {
                $where = sprintf($this->l('Grupo %s'), $row['group_name']);
            }
            $qty = (int) $row['quantity'];
            $out[] = array(
                'date' => $this->formatDate($row['date_add']),
                'employee' => $row['employee'],
                'product' => $row['product_name'],
                'id_product' => (int) $row['id_product'],
                'reference' => $row['reference'],
                'operation' => $row['operation'] === 'add'
                    ? sprintf($this->l('Sumar %s'), ($qty > 0 ? '+' : '') . $qty)
                    : sprintf($this->l('Fijar en %d'), $qty),
                'source' => $row['source'] === 'manual' ? $this->l('Manual') : $row['source'],
                'document' => $row['document'],
                'before' => (int) $row['qty_before'],
                'after' => (int) $row['qty_after'],
                'shop' => $where,
            );
        }

        return $out;
    }

    /** Fecha dd/mm/aaaa hh:mm en hora de Madrid */
    protected function formatDate($date)
    {
        try {
            $dt = new DateTime($date);
            $dt->setTimezone(new DateTimeZone('Europe/Madrid'));

            return $dt->format('d/m/Y H:i');
        } catch (Exception $e) {
            return $date;
        }
    }

    protected function renderMain()
    {
        $target = $this->getStockTarget();
        $filters = $this->getFilters();
        $baseUrl = $this->getBaseUrl();

        $list = array('rows' => array(), 'total' => 0, 'page' => 1, 'pages' => 1);
        if ($target['ok']) {
            $list = $this->getProducts($filters, $target);
        }

        // Parámetros del filtro para los enlaces de paginación
        $query = array(
            'jst_q' => $filters['q'],
            'jst_cat' => $filters['cat'] ?: '',
            'jst_out' => $filters['out'] ?: '',
            'jst_inactive' => $filters['inactive'] ?: '',
            'jst_sort' => $filters['sort'],
            'jst_n' => $filters['n'],
        );
        $pageUrl = $baseUrl . '&' . http_build_query(array_filter($query, 'strlen'));

        $pages = array();
        $from = max(1, $list['page'] - 3);
        $to = min($list['pages'], $list['page'] + 3);
        for ($i = $from; $i <= $to; ++$i) {
            $pages[] = $i;
        }

        $mode = isset($this->context->cookie->josrastock_mode) && $this->context->cookie->josrastock_mode === 'add' ? 'add' : 'set';
        $tab = Tools::getValue('jst_tab') === 'history' ? 'history' : 'stock';

        $this->context->smarty->assign(array(
            'jst' => array(
                'base_url' => $baseUrl,
                'page_url' => $pageUrl,
                'token' => Tools::getAdminTokenLite('AdminModules'),
                'module_name' => $this->name,
                'module_url' => $this->_path,
                'version' => $this->version,
                'target' => $target,
                'filters' => $filters,
                'per_page_options' => $this->perPageOptions,
                'categories' => $this->getCategoryOptions(),
                'list' => $list,
                'pages' => $pages,
                'mode' => $mode,
                'tab' => $tab,
                'history' => $tab === 'history' ? $this->getHistory() : array(),
                'history_limit' => self::HISTORY_LIMIT,
                'multistore' => Shop::isFeatureActive(),
                'stock_management' => (bool) Configuration::get('PS_STOCK_MANAGEMENT'),
            ),
        ));

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->name . '/views/templates/admin/main.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* AJAX                                                                */
    /* ------------------------------------------------------------------ */

    protected function processAjax()
    {
        $action = (string) Tools::getValue('jst_action');

        try {
            if ($action === 'mode') {
                $this->context->cookie->josrastock_mode = Tools::getValue('jst_mode') === 'add' ? 'add' : 'set';
                $this->context->cookie->write();
                $this->jsonOut(array('ok' => true));
            }

            $target = $this->getStockTarget();
            if (!$target['ok']) {
                $this->jsonOut(array('ok' => false, 'error' => $target['error']));
            }

            if ($action === 'combinations') {
                $this->jsonOut($this->ajaxCombinations($target));
            }
            if ($action === 'save') {
                $this->jsonOut($this->ajaxSave($target));
            }

            $this->jsonOut(array('ok' => false, 'error' => sprintf($this->l('Acción desconocida: «%s».'), $action)));
        } catch (Exception $e) {
            $this->jsonOut(array('ok' => false, 'error' => sprintf($this->l('Error de la tienda al procesar la petición: %s'), $e->getMessage())));
        } catch (Throwable $e) {
            $this->jsonOut(array('ok' => false, 'error' => sprintf($this->l('Error de la tienda al procesar la petición: %s'), $e->getMessage())));
        }
    }

    protected function jsonOut(array $data)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data);
        exit;
    }

    protected function ajaxCombinations(array $target)
    {
        $idProduct = (int) Tools::getValue('jst_id');
        $idLang = (int) $this->context->language->id;
        $shopIds = implode(',', $this->getShopIds());

        $rows = Db::getInstance()->executeS('
            SELECT pa.`id_product_attribute`, pa.`reference`, pa.`ean13`, pa.`default_on`,
                IFNULL(sa.`quantity`, 0) AS quantity,
                (SELECT GROUP_CONCAT(CONCAT(agl.`name`, \': \', al.`name`) ORDER BY ag.`position`, a.`position` SEPARATOR \', \')
                    FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                    INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.`id_attribute` = pac.`id_attribute`)
                    INNER JOIN `' . _DB_PREFIX_ . 'attribute_group` ag ON (ag.`id_attribute_group` = a.`id_attribute_group`)
                    LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = ' . $idLang . ')
                    LEFT JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON (agl.`id_attribute_group` = ag.`id_attribute_group` AND agl.`id_lang` = ' . $idLang . ')
                    WHERE pac.`id_product_attribute` = pa.`id_product_attribute`) AS label
            FROM `' . _DB_PREFIX_ . 'product_attribute` pa
            LEFT JOIN `' . _DB_PREFIX_ . 'stock_available` sa ON (sa.`id_product` = pa.`id_product` AND sa.`id_product_attribute` = pa.`id_product_attribute` '
            . StockAvailable::addSqlShopRestriction(null, $target['id_shop'], 'sa') . ')
            WHERE pa.`id_product` = ' . $idProduct . '
                AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas WHERE pas.`id_product_attribute` = pa.`id_product_attribute` AND pas.`id_shop` IN (' . $shopIds . '))
            ORDER BY pa.`id_product_attribute` ASC');

        if (!is_array($rows)) {
            return array('ok' => false, 'error' => $this->l('No se han podido leer las combinaciones de la base de datos.'));
        }

        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id' => (int) $row['id_product_attribute'],
                'label' => (string) $row['label'] !== '' ? (string) $row['label'] : sprintf($this->l('Combinación #%d'), $row['id_product_attribute']),
                'reference' => (string) $row['reference'],
                'ean13' => (string) $row['ean13'],
                'default' => (int) $row['default_on'] ? 1 : 0,
                'quantity' => (int) $row['quantity'],
            );
        }

        return array('ok' => true, 'rows' => $out);
    }

    protected function ajaxSave(array $target)
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || Tools::strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
            return array('ok' => false, 'error' => $this->l('Petición no válida: el stock solo se guarda por POST.'));
        }

        $idProduct = (int) Tools::getValue('jst_id');
        $idPa = (int) Tools::getValue('jst_ipa');
        $raw = trim((string) Tools::getValue('jst_qty'));
        $mode = Tools::getValue('jst_mode') === 'add' ? 'add' : 'set';

        if (!preg_match('/^-?[0-9]{1,7}$/', $raw)) {
            return array('ok' => false, 'error' => sprintf($this->l('«%s» no es una cantidad válida: escribe un número entero (máximo 7 cifras).'), Tools::substr($raw, 0, 20)));
        }
        $qty = (int) $raw;
        if ($mode === 'set' && $qty < 0) {
            return array('ok' => false, 'error' => $this->l('Al fijar, el stock no puede ser negativo. Para restar, cambia a «Sumar» y escribe la cantidad en negativo.'));
        }

        $product = new Product($idProduct, false, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($product)) {
            return array('ok' => false, 'error' => sprintf($this->l('El producto #%d ya no existe.'), $idProduct));
        }

        $label = '';
        $reference = (string) $product->reference;
        if ($idPa) {
            $combo = Db::getInstance()->getRow('SELECT `id_product`, `reference` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . $idPa);
            if (!$combo || (int) $combo['id_product'] !== $idProduct) {
                return array('ok' => false, 'error' => $this->l('Esta combinación ya no existe o no es de este producto. Recarga la página.'));
            }
            if ((string) $combo['reference'] !== '') {
                $reference = (string) $combo['reference'];
            }
            $label = $this->getCombinationLabel($idPa);
        } elseif ($product->hasAttributes()) {
            return array('ok' => false, 'error' => $this->l('Este producto tiene combinaciones: el stock se mete en cada combinación, no en el total.'));
        }

        $before = (int) StockAvailable::getQuantityAvailableByProduct($idProduct, $idPa, $target['id_shop']);
        $delta = $mode === 'add' ? $qty : $qty - $before;

        if ($delta === 0) {
            return array(
                'ok' => true,
                'unchanged' => true,
                'before' => $before,
                'after' => $before,
                'total' => $idPa ? (int) StockAvailable::getQuantityAvailableByProduct($idProduct, 0, $target['id_shop']) : null,
            );
        }

        $movement = array();
        if ($target['id_shop']) {
            $movement['id_shop'] = (int) $target['id_shop'];
        }
        // Así saltan los hooks (actionUpdateQuantity), los avisos de stock bajo, los packs y el movimiento de stock nativo
        if (!StockAvailable::updateQuantity($idProduct, $idPa, $delta, $target['id_shop'], true, $movement)) {
            return array('ok' => false, 'error' => sprintf($this->l('PrestaShop no ha aceptado el cambio de stock del producto #%d.'), $idProduct));
        }
        Cache::clean('StockAvailable::getQuantityAvailableByProduct_' . $idProduct . '*');

        $after = (int) StockAvailable::getQuantityAvailableByProduct($idProduct, $idPa, $target['id_shop']);
        $total = $idPa ? (int) StockAvailable::getQuantityAvailableByProduct($idProduct, 0, $target['id_shop']) : null;

        $this->log($product, $idPa, $label, $reference, $mode, $qty, $before, $after, $target);

        return array(
            'ok' => true,
            'unchanged' => false,
            'before' => $before,
            'after' => $after,
            'delta' => $delta,
            'total' => $total,
        );
    }

    protected function getCombinationLabel($idPa)
    {
        $idLang = (int) $this->context->language->id;

        return (string) Db::getInstance()->getValue('
            SELECT GROUP_CONCAT(CONCAT(agl.`name`, \': \', al.`name`) ORDER BY ag.`position`, a.`position` SEPARATOR \', \')
            FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
            INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.`id_attribute` = pac.`id_attribute`)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_group` ag ON (ag.`id_attribute_group` = a.`id_attribute_group`)
            LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = ' . $idLang . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON (agl.`id_attribute_group` = ag.`id_attribute_group` AND agl.`id_lang` = ' . $idLang . ')
            WHERE pac.`id_product_attribute` = ' . (int) $idPa);
    }

    /**
     * Registro de cada cambio. $source y $document quedan para la recepción de mercancía.
     */
    public function log($product, $idPa, $label, $reference, $mode, $qty, $before, $after, array $target, $source = 'manual', $document = '')
    {
        $employee = $this->context->employee;
        $name = is_array($product->name) ? (string) reset($product->name) : (string) $product->name;
        if ($label !== '') {
            $name .= ' — ' . $label;
        }

        $idShop = (int) $target['id_shop'];
        $idGroup = 0;
        if (!$idShop && Shop::isFeatureActive()) {
            $idGroup = (int) Shop::getContextShopGroupID();
        }

        return Db::getInstance()->insert('josrastock_log', array(
            'id_product' => (int) $product->id,
            'id_product_attribute' => (int) $idPa,
            'id_shop' => $idShop,
            'id_shop_group' => $idGroup,
            'id_employee' => $employee ? (int) $employee->id : 0,
            'employee' => pSQL($employee ? Tools::substr(trim($employee->firstname . ' ' . $employee->lastname), 0, 128) : ''),
            'product_name' => pSQL(Tools::substr($name, 0, 255)),
            'reference' => pSQL(Tools::substr($reference, 0, 64)),
            'operation' => $mode === 'add' ? 'add' : 'set',
            'source' => pSQL(Tools::substr($source, 0, 32)),
            'document' => pSQL(Tools::substr($document, 0, 64)),
            'quantity' => (int) $qty,
            'qty_before' => (int) $before,
            'qty_after' => (int) $after,
            'date_add' => date('Y-m-d H:i:s'),
        ));
    }
}
