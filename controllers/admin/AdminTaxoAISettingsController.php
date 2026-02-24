<?php
/**
 * TaxoAI Admin Settings Controller
 *
 * Redirects to the module configuration page.
 *
 * @author    TaxoAI
 * @copyright TaxoAI
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTaxoAISettingsController extends ModuleAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
    }

    /**
     * Redirect to module configuration page
     */
    public function initContent()
    {
        $redirectUrl = $this->context->link->getAdminLink('AdminModules')
            . '&configure=taxoai&tab_module=administration&module_name=taxoai';

        Tools::redirectAdmin($redirectUrl);
    }
}
