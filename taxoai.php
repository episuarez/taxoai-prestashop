<?php
/**
 * TaxoAI - Automatic product categorization and SEO content generation
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/TaxoAIApiClient.php';
require_once dirname(__FILE__) . '/classes/TaxoAIUsageTracker.php';
require_once dirname(__FILE__) . '/classes/TaxoAIProductAnalyzer.php';
require_once dirname(__FILE__) . '/classes/TaxoAISEOApplier.php';
require_once dirname(__FILE__) . '/classes/TaxoAICategoryMapper.php';
require_once dirname(__FILE__) . '/classes/TaxoAIFeatureMapper.php';
require_once dirname(__FILE__) . '/classes/TaxoAIBulkAnalyzer.php';

class TaxoAI extends Module
{
    /**
     * Configuration keys used by this module
     */
    const CONFIG_KEYS = array(
        'TAXOAI_API_KEY',
        'TAXOAI_LANGUAGE',
        'TAXOAI_AUTO_ANALYZE',
        'TAXOAI_CONFIDENCE_THRESHOLD',
        'TAXOAI_ANALYZE_IMAGES',
        'TAXOAI_UPDATE_PRODUCT_NAME',
        'TAXOAI_UPDATE_DESCRIPTION',
        'TAXOAI_AUTO_MAP_CATEGORIES',
        'TAXOAI_AUTO_CREATE_FEATURES',
        'TAXOAI_USAGE_COUNT',
        'TAXOAI_USAGE_MONTH',
        'TAXOAI_CACHED_USAGE',
        'TAXOAI_CACHED_TIER',
        'TAXOAI_CACHED_AT',
    );

    /**
     * Admin tab classes installed by this module
     */
    const ADMIN_TABS = array(
        array(
            'class_name' => 'AdminTaxoAISettings',
            'name' => 'TaxoAI Settings',
            'parent' => 'AdminCatalog',
            'visible' => false,
        ),
        array(
            'class_name' => 'AdminTaxoAIAnalyze',
            'name' => 'TaxoAI Analyze',
            'parent' => 'AdminCatalog',
            'visible' => false,
        ),
    );

    public function __construct()
    {
        $this->name = 'taxoai';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'TaxoAI';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.0.0',
            'max' => _PS_VERSION_,
        );
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('TaxoAI');
        $this->description = $this->l('Automatic product categorization and SEO content generation powered by AI.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall TaxoAI? All analysis data will be lost.');
    }

    /**
     * Install the module
     *
     * @return bool
     */
    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        // Register hooks
        if (!$this->registerHook('actionProductSave')
            || !$this->registerHook('displayAdminProductsExtra')
            || !$this->registerHook('displayBackOfficeHeader')
        ) {
            return false;
        }

        // Execute install SQL
        if (!$this->executeSqlFile('install')) {
            return false;
        }

        // Install admin tabs
        if (!$this->installTabs()) {
            return false;
        }

        // Set default configuration values
        Configuration::updateValue('TAXOAI_LANGUAGE', 'es');
        Configuration::updateValue('TAXOAI_AUTO_ANALYZE', 0);
        Configuration::updateValue('TAXOAI_CONFIDENCE_THRESHOLD', '0.7');
        Configuration::updateValue('TAXOAI_ANALYZE_IMAGES', 0);
        Configuration::updateValue('TAXOAI_UPDATE_PRODUCT_NAME', 0);
        Configuration::updateValue('TAXOAI_UPDATE_DESCRIPTION', 0);
        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', 0);
        Configuration::updateValue('TAXOAI_AUTO_CREATE_FEATURES', 0);
        Configuration::updateValue('TAXOAI_USAGE_COUNT', 0);
        Configuration::updateValue('TAXOAI_USAGE_MONTH', date('Y-m'));

        return true;
    }

    /**
     * Uninstall the module
     *
     * @return bool
     */
    public function uninstall()
    {
        // Execute uninstall SQL
        $this->executeSqlFile('uninstall');

        // Remove configuration keys
        foreach (self::CONFIG_KEYS as $key) {
            Configuration::deleteByName($key);
        }

        // Uninstall admin tabs
        $this->uninstallTabs();

        return parent::uninstall();
    }

    /**
     * Execute SQL file
     *
     * @param string $filename SQL file name without extension
     * @return bool
     */
    protected function executeSqlFile($filename)
    {
        $filePath = dirname(__FILE__) . '/sql/' . $filename . '.sql';

        if (!file_exists($filePath)) {
            return false;
        }

        $sql = Tools::file_get_contents($filePath);

        if (empty($sql)) {
            return false;
        }

        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);
        $queries = preg_split('/;\s*[\r\n]+/', $sql);

        foreach ($queries as $query) {
            $query = trim($query);
            if (!empty($query)) {
                if (!Db::getInstance()->execute($query)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Install admin tabs
     *
     * @return bool
     */
    protected function installTabs()
    {
        foreach (self::ADMIN_TABS as $tabConfig) {
            $tab = new Tab();
            $tab->active = 1;
            $tab->class_name = $tabConfig['class_name'];
            $tab->module = $this->name;
            $tab->id_parent = (int) Tab::getIdFromClassName($tabConfig['parent']);

            $languages = Language::getLanguages(false);
            foreach ($languages as $lang) {
                $tab->name[$lang['id_lang']] = $tabConfig['name'];
            }

            if (!$tab->add()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Uninstall admin tabs
     *
     * @return bool
     */
    protected function uninstallTabs()
    {
        foreach (self::ADMIN_TABS as $tabConfig) {
            $idTab = (int) Tab::getIdFromClassName($tabConfig['class_name']);
            if ($idTab) {
                $tab = new Tab($idTab);
                $tab->delete();
            }
        }

        return true;
    }

    /**
     * Module configuration page
     *
     * @return string HTML content
     */
    public function getContent()
    {
        $output = '';

        // Handle form submission
        if (Tools::isSubmit('submitTaxoAISettings')) {
            $output .= $this->processSettingsForm();
        }

        // Handle connection test
        if (Tools::isSubmit('testTaxoAIConnection')) {
            $output .= $this->testConnection();
        }

        // Get usage data
        $usageData = TaxoAIUsageTracker::getUsage();

        // Assign template variables
        $this->context->smarty->assign(array(
            'module_dir' => $this->_path,
            'module_version' => $this->version,
            'api_key_configured' => !empty(Configuration::get('TAXOAI_API_KEY')),
            'usage_data' => $usageData,
            'bulk_analyze_link' => $this->context->link->getAdminLink('AdminTaxoAIAnalyze') . '&action=bulk',
        ));

        $output .= $this->context->smarty->fetch($this->local_path . 'views/templates/admin/settings.tpl');
        $output .= $this->renderSettingsForm();

        return $output;
    }

    /**
     * Process settings form submission
     *
     * @return string HTML messages
     */
    protected function processSettingsForm()
    {
        $output = '';
        $errors = array();

        // Validate API key
        $apiKey = trim(Tools::getValue('TAXOAI_API_KEY'));
        if (empty($apiKey)) {
            $errors[] = $this->l('API Key is required.');
        }

        // Validate confidence threshold
        $threshold = (float) Tools::getValue('TAXOAI_CONFIDENCE_THRESHOLD');
        if ($threshold < 0 || $threshold > 1) {
            $errors[] = $this->l('Confidence threshold must be between 0 and 1.');
        }

        // Validate language
        $language = Tools::getValue('TAXOAI_LANGUAGE');
        if (!in_array($language, array('es', 'en', 'pt'))) {
            $errors[] = $this->l('Invalid language selected.');
        }

        if (!empty($errors)) {
            foreach ($errors as $error) {
                $output .= $this->displayError($error);
            }
            return $output;
        }

        // Save configuration
        Configuration::updateValue('TAXOAI_API_KEY', $apiKey);
        Configuration::updateValue('TAXOAI_LANGUAGE', $language);
        Configuration::updateValue('TAXOAI_AUTO_ANALYZE', (int) Tools::getValue('TAXOAI_AUTO_ANALYZE'));
        Configuration::updateValue('TAXOAI_CONFIDENCE_THRESHOLD', (string) $threshold);
        Configuration::updateValue('TAXOAI_ANALYZE_IMAGES', (int) Tools::getValue('TAXOAI_ANALYZE_IMAGES'));
        Configuration::updateValue('TAXOAI_UPDATE_PRODUCT_NAME', (int) Tools::getValue('TAXOAI_UPDATE_PRODUCT_NAME'));
        Configuration::updateValue('TAXOAI_UPDATE_DESCRIPTION', (int) Tools::getValue('TAXOAI_UPDATE_DESCRIPTION'));
        Configuration::updateValue('TAXOAI_AUTO_MAP_CATEGORIES', (int) Tools::getValue('TAXOAI_AUTO_MAP_CATEGORIES'));
        Configuration::updateValue('TAXOAI_AUTO_CREATE_FEATURES', (int) Tools::getValue('TAXOAI_AUTO_CREATE_FEATURES'));

        $output .= $this->displayConfirmation($this->l('Settings saved successfully.'));

        return $output;
    }

    /**
     * Test API connection
     *
     * @return string HTML message
     */
    protected function testConnection()
    {
        $usage = TaxoAIApiClient::getUsage();

        if ($usage === false) {
            return $this->displayError($this->l('Connection failed. Please verify your API key.'));
        }

        return $this->displayConfirmation(
            sprintf(
                $this->l('Connection successful! Tier: %s | Usage: %d / %d products this month.'),
                $usage['tier'],
                $usage['products_used_this_month'],
                $usage['products_limit']
            )
        );
    }

    /**
     * Render the settings form using HelperForm
     *
     * @return string HTML form
     */
    protected function renderSettingsForm()
    {
        $fieldsForm = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('TaxoAI Configuration'),
                    'icon' => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'type' => 'text',
                        'label' => $this->l('API Key'),
                        'name' => 'TAXOAI_API_KEY',
                        'desc' => $this->l('Enter your TaxoAI API key. Get one at https://taxoai.dev'),
                        'required' => true,
                        'class' => 'fixed-width-xxl',
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Default Language'),
                        'name' => 'TAXOAI_LANGUAGE',
                        'desc' => $this->l('Language for AI analysis and SEO content generation.'),
                        'options' => array(
                            'query' => array(
                                array('id' => 'es', 'name' => $this->l('Spanish')),
                                array('id' => 'en', 'name' => $this->l('English')),
                                array('id' => 'pt', 'name' => $this->l('Portuguese')),
                            ),
                            'id' => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Auto-analyze on save'),
                        'name' => 'TAXOAI_AUTO_ANALYZE',
                        'desc' => $this->l('Automatically analyze products when they are saved.'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Confidence Threshold'),
                        'name' => 'TAXOAI_CONFIDENCE_THRESHOLD',
                        'desc' => $this->l('Minimum confidence level (0.0 to 1.0) to auto-apply results. Default: 0.7'),
                        'class' => 'fixed-width-sm',
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Analyze Images'),
                        'name' => 'TAXOAI_ANALYZE_IMAGES',
                        'desc' => $this->l('Send product images for AI visual analysis (uses more quota).'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'images_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'images_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Update Product Name'),
                        'name' => 'TAXOAI_UPDATE_PRODUCT_NAME',
                        'desc' => $this->l('Overwrite product name with AI-optimized title.'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'name_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'name_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Update Description'),
                        'name' => 'TAXOAI_UPDATE_DESCRIPTION',
                        'desc' => $this->l('Overwrite product description with AI-optimized content.'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'desc_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'desc_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Auto-map Categories'),
                        'name' => 'TAXOAI_AUTO_MAP_CATEGORIES',
                        'desc' => $this->l('Automatically assign matching PrestaShop categories from Google taxonomy.'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'cat_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'cat_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Auto-create Features'),
                        'name' => 'TAXOAI_AUTO_CREATE_FEATURES',
                        'desc' => $this->l('Automatically create product features (color, material, etc.) from analysis.'),
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'feat_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'feat_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Save Settings'),
                    'class' => 'btn btn-default pull-right',
                ),
                'buttons' => array(
                    array(
                        'title' => $this->l('Test Connection'),
                        'icon' => 'process-icon-refresh',
                        'name' => 'testTaxoAIConnection',
                        'type' => 'submit',
                        'class' => 'btn btn-default',
                    ),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG')
            ? Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG')
            : 0;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitTaxoAISettings';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        // Load current values
        $helper->fields_value = array(
            'TAXOAI_API_KEY' => Configuration::get('TAXOAI_API_KEY'),
            'TAXOAI_LANGUAGE' => Configuration::get('TAXOAI_LANGUAGE'),
            'TAXOAI_AUTO_ANALYZE' => Configuration::get('TAXOAI_AUTO_ANALYZE'),
            'TAXOAI_CONFIDENCE_THRESHOLD' => Configuration::get('TAXOAI_CONFIDENCE_THRESHOLD'),
            'TAXOAI_ANALYZE_IMAGES' => Configuration::get('TAXOAI_ANALYZE_IMAGES'),
            'TAXOAI_UPDATE_PRODUCT_NAME' => Configuration::get('TAXOAI_UPDATE_PRODUCT_NAME'),
            'TAXOAI_UPDATE_DESCRIPTION' => Configuration::get('TAXOAI_UPDATE_DESCRIPTION'),
            'TAXOAI_AUTO_MAP_CATEGORIES' => Configuration::get('TAXOAI_AUTO_MAP_CATEGORIES'),
            'TAXOAI_AUTO_CREATE_FEATURES' => Configuration::get('TAXOAI_AUTO_CREATE_FEATURES'),
        );

        return $helper->generateForm(array($fieldsForm));
    }

    /**
     * Hook: actionProductSave - Auto-analyze product on save
     *
     * @param array $params Hook parameters
     */
    public function hookActionProductSave($params)
    {
        if (!Configuration::get('TAXOAI_AUTO_ANALYZE')) {
            return;
        }

        if (empty(Configuration::get('TAXOAI_API_KEY'))) {
            return;
        }

        $idProduct = (int) $params['id_product'];
        if (!$idProduct) {
            return;
        }

        $langId = (int) Configuration::get('PS_LANG_DEFAULT');
        $langMap = array(
            'es' => null,
            'en' => null,
            'pt' => null,
        );

        $languages = Language::getLanguages(false);
        $configLang = Configuration::get('TAXOAI_LANGUAGE');

        foreach ($languages as $lang) {
            $isoCode = $lang['iso_code'];
            if (isset($langMap[$isoCode])) {
                $langMap[$isoCode] = (int) $lang['id_lang'];
            }
        }

        if (isset($langMap[$configLang]) && $langMap[$configLang]) {
            $langId = $langMap[$configLang];
        }

        try {
            $analyzer = new TaxoAIProductAnalyzer();
            $analyzer->analyze($idProduct, $langId, false);
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'TaxoAI: Auto-analyze failed for product ' . $idProduct . ': ' . $e->getMessage(),
                3,
                null,
                'Product',
                $idProduct,
                true
            );
        }
    }

    /**
     * Hook: displayAdminProductsExtra - Add TaxoAI tab to product edit page
     *
     * @param array $params Hook parameters
     * @return string HTML content
     */
    public function hookDisplayAdminProductsExtra($params)
    {
        $idProduct = (int) $params['id_product'];

        if (!$idProduct) {
            return '';
        }

        $langId = (int) Configuration::get('PS_LANG_DEFAULT');

        // Get existing analysis
        $analysis = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'taxoai_product_analysis`
             WHERE `id_product` = ' . $idProduct . '
             AND `id_lang` = ' . $langId
        );

        // Parse JSON fields
        if ($analysis) {
            $analysis['keywords_array'] = !empty($analysis['keywords'])
                ? json_decode($analysis['keywords'], true)
                : array();
            $analysis['tags_array'] = !empty($analysis['tags'])
                ? json_decode($analysis['tags'], true)
                : array();
            $analysis['attributes_array'] = !empty($analysis['attributes'])
                ? json_decode($analysis['attributes'], true)
                : array();
            $analysis['image_analysis_array'] = !empty($analysis['image_analysis'])
                ? json_decode($analysis['image_analysis'], true)
                : array();
        }

        // Get usage data
        $usageData = TaxoAIUsageTracker::getUsage();

        $this->context->smarty->assign(array(
            'id_product' => $idProduct,
            'id_lang' => $langId,
            'analysis' => $analysis,
            'usage_data' => $usageData,
            'api_key_configured' => !empty(Configuration::get('TAXOAI_API_KEY')),
            'analyze_url' => $this->context->link->getAdminLink('AdminTaxoAIAnalyze'),
            'module_dir' => $this->_path,
            'taxoai_token' => Tools::getAdminTokenLite('AdminTaxoAIAnalyze'),
        ));

        return $this->display(__FILE__, 'views/templates/admin/product_tab.tpl');
    }

    /**
     * Hook: displayBackOfficeHeader - Enqueue CSS and JS in back office
     */
    public function hookDisplayBackOfficeHeader()
    {
        $controller = Tools::getValue('controller');
        $configure = Tools::getValue('configure');

        $isProductPage = ($controller === 'AdminProducts');
        $isModulePage = ($configure === $this->name);
        $isTaxoAIPage = in_array($controller, array('AdminTaxoAISettings', 'AdminTaxoAIAnalyze'));

        if ($isProductPage || $isModulePage || $isTaxoAIPage) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin.css');

            if ($isProductPage) {
                $this->context->controller->addJS($this->_path . 'views/js/admin-analyze.js');
            }

            if ($isTaxoAIPage && $controller === 'AdminTaxoAIAnalyze') {
                $this->context->controller->addJS($this->_path . 'views/js/admin-bulk.js');
            }
        }
    }
}
