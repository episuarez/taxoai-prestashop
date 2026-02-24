<?php
/**
 * TaxoAI Test Bootstrap
 *
 * Sets up stub classes and constants for unit testing without a full PrestaShop environment.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

// Define PrestaShop constants
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '1.7.8.0');
}

if (!defined('_DB_PREFIX_')) {
    define('_DB_PREFIX_', 'ps_');
}

if (!defined('_PS_MODULE_DIR_')) {
    define('_PS_MODULE_DIR_', dirname(__DIR__) . '/');
}

if (!defined('_MODULE_DIR_')) {
    define('_MODULE_DIR_', '/modules/');
}

// --- Stub: Configuration ---
if (!class_exists('Configuration')) {
    class Configuration
    {
        private static $values = array();

        public static function get($key)
        {
            return isset(self::$values[$key]) ? self::$values[$key] : false;
        }

        public static function updateValue($key, $value)
        {
            self::$values[$key] = $value;
            return true;
        }

        public static function deleteByName($key)
        {
            unset(self::$values[$key]);
            return true;
        }

        public static function reset()
        {
            self::$values = array();
        }

        public static function getAll()
        {
            return self::$values;
        }
    }
}

// --- Stub: Module ---
if (!class_exists('Module')) {
    class Module
    {
        public $name;
        public $tab;
        public $version;
        public $author;
        public $need_instance;
        public $ps_versions_compliancy;
        public $bootstrap;
        public $displayName;
        public $description;
        public $confirmUninstall;
        public $table;
        public $identifier;

        public function __construct()
        {
        }

        public function l($string)
        {
            return $string;
        }

        public function install()
        {
            return true;
        }

        public function uninstall()
        {
            return true;
        }

        public function registerHook($hookName)
        {
            return true;
        }

        public function display($file, $template)
        {
            return '';
        }

        public function displayError($message)
        {
            return '<div class="alert alert-danger">' . $message . '</div>';
        }

        public function displayConfirmation($message)
        {
            return '<div class="alert alert-success">' . $message . '</div>';
        }
    }
}

// --- Stub: Product ---
if (!class_exists('Product')) {
    class Product
    {
        public $id;
        public $name = array();
        public $description = array();
        public $description_short = array();
        public $meta_title = array();
        public $meta_description = array();
        public $link_rewrite = array();
        public $price = 0;
        public $reference = '';
        public $active = 1;
        private $saved = false;
        private $categories = array();

        public function __construct($id = null, $full = false, $langId = null)
        {
            if ($id) {
                $this->id = (int) $id;
            }
        }

        public function save()
        {
            $this->saved = true;
            return true;
        }

        public function wasSaved()
        {
            return $this->saved;
        }

        public function getCategories()
        {
            return $this->categories;
        }

        public function setCategories($categories)
        {
            $this->categories = $categories;
        }

        public function updateCategories($categories)
        {
            $this->categories = $categories;
            return true;
        }
    }
}

// --- Stub: Validate ---
if (!class_exists('Validate')) {
    class Validate
    {
        public static function isLoadedObject($object)
        {
            return is_object($object) && isset($object->id) && $object->id > 0;
        }
    }
}

// --- Stub: Tag ---
if (!class_exists('Tag')) {
    class Tag
    {
        public static $addedTags = array();

        public static function addTags($langId, $productId, $tagString)
        {
            self::$addedTags[] = array(
                'lang_id' => $langId,
                'product_id' => $productId,
                'tags' => $tagString,
            );
            return true;
        }

        public static function reset()
        {
            self::$addedTags = array();
        }
    }
}

// --- Stub: Tools ---
if (!class_exists('Tools')) {
    class Tools
    {
        private static $values = array();

        public static function getValue($key, $default = '')
        {
            return isset(self::$values[$key]) ? self::$values[$key] : $default;
        }

        public static function setValue($key, $value)
        {
            self::$values[$key] = $value;
        }

        public static function isSubmit($key)
        {
            return isset(self::$values[$key]);
        }

        public static function getAdminTokenLite($controller)
        {
            return md5($controller . 'test_token');
        }

        public static function file_get_contents($url)
        {
            return file_get_contents($url);
        }

        public static function str2url($string)
        {
            $string = trim($string);
            $string = strtolower($string);
            $string = preg_replace('/[^a-z0-9\s-]/', '', $string);
            $string = preg_replace('/[\s-]+/', '-', $string);
            return trim($string, '-');
        }

        public static function strlen($string)
        {
            return function_exists('mb_strlen') ? mb_strlen($string) : strlen($string);
        }

        public static function substr($string, $start, $length = null)
        {
            if ($length !== null) {
                return function_exists('mb_substr') ? mb_substr($string, $start, $length) : substr($string, $start, $length);
            }
            return function_exists('mb_substr') ? mb_substr($string, $start) : substr($string, $start);
        }

        public static function redirectAdmin($url)
        {
            // No-op in tests
        }

        public static function reset()
        {
            self::$values = array();
        }
    }
}

// --- Stub: Db ---
if (!class_exists('Db')) {
    class Db
    {
        private static $instance = null;
        public $queries = array();
        public $mockResults = array();
        public $mockValues = array();

        public static function getInstance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function execute($sql)
        {
            $this->queries[] = $sql;
            return true;
        }

        public function executeS($sql)
        {
            $this->queries[] = $sql;
            return isset($this->mockResults[$sql]) ? $this->mockResults[$sql] : array();
        }

        public function getRow($sql)
        {
            $this->queries[] = $sql;
            return isset($this->mockResults[$sql]) ? $this->mockResults[$sql] : false;
        }

        public function getValue($sql)
        {
            $this->queries[] = $sql;
            return isset($this->mockValues[$sql]) ? $this->mockValues[$sql] : false;
        }

        public function setMockResult($sql, $result)
        {
            $this->mockResults[$sql] = $result;
        }

        public function setMockValue($sql, $value)
        {
            $this->mockValues[$sql] = $value;
        }

        public static function reset()
        {
            self::$instance = null;
        }
    }
}

// --- Stub: Context ---
if (!class_exists('Context')) {
    class Context
    {
        private static $instance = null;
        public $link;
        public $shop;
        public $smarty;
        public $controller;
        public $language;

        public function __construct()
        {
            $this->link = new Link();
            $this->shop = new stdClass();
            $this->shop->id = 1;
            $this->language = new stdClass();
            $this->language->id = 1;
        }

        public static function getContext()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public static function reset()
        {
            self::$instance = null;
        }
    }
}

// --- Stub: Link ---
if (!class_exists('Link')) {
    class Link
    {
        public function getAdminLink($controller, $withToken = true)
        {
            return 'index.php?controller=' . $controller . '&token=test';
        }

        public function getImageLink($linkRewrite, $idImage, $imageType)
        {
            return 'https://shop.example.com/img/p/' . $idImage . '-' . $imageType . '.jpg';
        }
    }
}

// --- Stub: Language ---
if (!class_exists('Language')) {
    class Language
    {
        public static function getLanguages($active = true)
        {
            return array(
                array('id_lang' => 1, 'iso_code' => 'es', 'name' => 'Spanish'),
                array('id_lang' => 2, 'iso_code' => 'en', 'name' => 'English'),
            );
        }
    }
}

// --- Stub: Image ---
if (!class_exists('Image')) {
    class Image
    {
        public static function getImages($langId, $productId)
        {
            return array(
                array('id_image' => 1),
                array('id_image' => 2),
            );
        }
    }
}

// --- Stub: Category ---
if (!class_exists('Category')) {
    class Category
    {
        public $id;
        public $name = array();
        public $link_rewrite = array();
        public $description = array();
        public $id_parent;
        public $active = 1;
        public $id_shop_default = 1;
        private static $nextId = 100;

        public function add()
        {
            $this->id = self::$nextId++;
            return true;
        }

        public function associateTo($shopIds)
        {
            return true;
        }
    }
}

// --- Stub: Feature ---
if (!class_exists('Feature')) {
    class Feature
    {
        public $id;
        public $name = array();
        private static $nextId = 200;

        public function add()
        {
            $this->id = self::$nextId++;
            return true;
        }
    }
}

// --- Stub: FeatureValue ---
if (!class_exists('FeatureValue')) {
    class FeatureValue
    {
        public $id;
        public $id_feature;
        public $value = array();
        public $custom = 0;
        private static $nextId = 300;

        public function add()
        {
            $this->id = self::$nextId++;
            return true;
        }
    }
}

// --- Stub: Tab ---
if (!class_exists('Tab')) {
    class Tab
    {
        public $id;
        public $active;
        public $class_name;
        public $module;
        public $id_parent;
        public $name = array();

        public function add()
        {
            return true;
        }

        public function delete()
        {
            return true;
        }

        public static function getIdFromClassName($className)
        {
            return 1;
        }
    }
}

// --- Stub: PrestaShopLogger ---
if (!class_exists('PrestaShopLogger')) {
    class PrestaShopLogger
    {
        public static $logs = array();

        public static function addLog($message, $severity = 1, $errorCode = null, $objectType = null, $objectId = null, $allowDuplicate = true)
        {
            self::$logs[] = array(
                'message' => $message,
                'severity' => $severity,
                'error_code' => $errorCode,
                'object_type' => $objectType,
                'object_id' => $objectId,
            );
        }

        public static function reset()
        {
            self::$logs = array();
        }
    }
}

// --- Stub: HelperForm ---
if (!class_exists('HelperForm')) {
    class HelperForm
    {
        public $show_toolbar;
        public $table;
        public $module;
        public $default_form_language;
        public $allow_employee_form_lang;
        public $identifier;
        public $submit_action;
        public $currentIndex;
        public $token;
        public $fields_value = array();

        public function generateForm($fieldsForm)
        {
            return '<form>Mock Form</form>';
        }
    }
}

// --- Stub: ModuleAdminController ---
if (!class_exists('ModuleAdminController')) {
    class ModuleAdminController
    {
        public $bootstrap;
        public $ajax;
        public $context;

        public function __construct()
        {
            $this->context = Context::getContext();
        }

        public function initContent()
        {
        }

        public function postProcess()
        {
        }
    }
}

// --- Helper function: pSQL ---
if (!function_exists('pSQL')) {
    function pSQL($string, $htmlOK = false)
    {
        return addslashes($string);
    }
}

// Load module classes
require_once dirname(__DIR__) . '/classes/TaxoAIApiClient.php';
require_once dirname(__DIR__) . '/classes/TaxoAIUsageTracker.php';
require_once dirname(__DIR__) . '/classes/TaxoAIProductAnalyzer.php';
require_once dirname(__DIR__) . '/classes/TaxoAISEOApplier.php';
require_once dirname(__DIR__) . '/classes/TaxoAICategoryMapper.php';
require_once dirname(__DIR__) . '/classes/TaxoAIFeatureMapper.php';
require_once dirname(__DIR__) . '/classes/TaxoAIBulkAnalyzer.php';
