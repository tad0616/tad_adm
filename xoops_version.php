<?php
$modversion = [];

global $xoopsConfig;

//---模組基本資訊---//
$modversion['name']        = _MI_TADADM_NAME;
$modversion['version']     = $_SESSION['xoops_version'] >= 20511 ? '3.9.4-Stable' : '3.94';
$modversion['description'] = _MI_TADADM_DESC;
$modversion['author']      = _MI_TADADM_AUTHOR;
$modversion['credits']     = _MI_TADADM_CREDITS;
$modversion['help']        = 'page=help';
$modversion['license']     = 'GNU GPL 2.0';
$modversion['license_url'] = 'www.gnu.org/licenses/gpl-2.0.html/';
$modversion['image']       = "images/logo_{$xoopsConfig['language']}.png";
$modversion['dirname']     = basename(__DIR__);

//---模組狀態資訊---//
// release: 2026-12-07 v3.93
$modversion['release_date']        = '2026/12/28'; // release: 2026-12-28 v3.94
$modversion['module_website_url']  = 'https://tad0616.net/';
$modversion['module_github_repository'] = 'tad0616/' . basename(__DIR__);
$modversion['module_website_name'] = _MI_TAD_WEB;
$modversion['module_status']       = 'release';
$modversion['author_website_url']  = 'https://tad0616.net/';
$modversion['author_website_name'] = _MI_TAD_WEB;
$modversion['min_php']             = 8.3;
$modversion['min_xoops']           = '2.5.11';

//---paypal資訊---//
$modversion['paypal'] = [
    'business'      => 'tad0616@gmail.com',
    'item_name'     => 'Donation : ' . _MI_TAD_WEB,
    'amount'        => 0,
    'currency_code' => 'USD',
];

//---模組資料表架構---//
$modversion['sqlfile']['mysql'] = 'sql/mysql.sql';
$modversion['tables']           = ['tad_adm'];

//---後台使用系統選單---//
$modversion['system_menu'] = 1;

//---後台管理介面設定---//
$modversion['hasAdmin']   = 1;
$modversion['adminindex'] = 'admin/index.php';
$modversion['adminmenu']  = 'admin/menu.php';

//---前台主選單設定---//
$modversion['hasMain'] = 1;
// $modversion['sub'] = [['name' => '申請狀態', 'url' => 'status.php']];

//---模組自動功能---//
$modversion['onInstall']   = 'include/onInstall.php';
$modversion['onUpdate']    = 'include/onUpdate.php';
$modversion['onUninstall'] = 'include/onUninstall.php';

//---偏好設定---//
$modversion['config'] = [
    [
        'name'        => 'list_amount',
        'title'       => '_MI_TADADM_LIST_AMOUNT',
        'description' => '_MI_TADADM_LIST_AMOUNT_DESC',
        'formtype'    => 'textbox',
        'valuetype'   => 'int',
        'default'     => '10',
    ],
    [
        'name'        => 'login',
        'title'       => '_MI_TADADM_LOGIN',
        'description' => '_MI_TADADM_LOGIN_DESC',
        'formtype'    => 'textbox',
        'valuetype'   => 'text',
        'default'     => '',
    ],
    [
        'name'        => 'module_id_temp',
        'title'       => '_MI_TADADM_MODULE_ID_TEMP',
        'description' => '_MI_TADADM_MODULE_ID_TEMP_DESC',
        'formtype'    => 'textarea',
        'valuetype'   => 'text',
        'default'     => '',
    ],
    [
        'name'        => 'block_id_temp',
        'title'       => '_MI_TADADM_BLOCK_ID_TEMP',
        'description' => '_MI_TADADM_BLOCK_ID_TEMP_DESC',
        'formtype'    => 'textarea',
        'valuetype'   => 'text',
        'default'     => '',
    ],
    [
        'name'        => 'ssh_port',
        'title'       => '_MI_TADADM_SSH_PORT',
        'description' => '_MI_TADADM_SSH_PORT_DESC',
        'formtype'    => 'textbox',
        'valuetype'   => 'int',
        'default'     => '22',
    ],
    [
        'name'        => 'source',
        'title'       => '_MI_TADADM_SOURCE',
        'description' => '_MI_TADADM_SOURCE_DESC',
        'formtype'    => 'textbox',
        'valuetype'   => 'text',
        'default'     => 'https://campus-xoops.tn.edu.tw',
    ],
    [
        'name'        => 'site_key',
        'title'       => '_MI_TADADM_SITE_KEY',
        'description' => '_MI_TADADM_SITE_KEY_DESC',
        'formtype'    => 'textbox',
        'valuetype'   => 'text',
        'default'     => '',
    ],
    [
        'name'        => 'use_forgot_passwd',
        'title'       => '_MI_TADADM_USE_FORGOT_PASSWD',
        'description' => '_MI_TADADM_USE_FORGOT_PASSWD_DESC',
        'formtype'    => 'yesno',
        'valuetype'   => 'int',
        'default'     => '1',
    ],
];

//---搜尋---//
$modversion['hasSearch'] = 0;
//$modversion['search']['file'] = "include/search.php";
//$modversion['search']['func'] = "搜尋函數名稱";

//---區塊設定 (索引為固定值，若欲刪除區塊記得補上索引，避免區塊重複)---//
$modversion['blocks'] = [
    1 => [
        'file'        => 'tad_adm_new.php',
        'name'        => _MI_TADADM_BNAME1,
        'description' => _MI_TADADM_BDESC1,
        'show_func'   => 'tad_adm_new',
        'template'    => 'tad_adm_new.tpl',
        'edit_func'   => 'tad_adm_new_edit',
        'options'     => '10',
    ],
];

//---樣板設定---//
$modversion['templates'] = [
    ['file' => 'tad_adm_adm_main.tpl', 'description' => 'tad_adm_adm_main.tpl'],
    ['file' => 'tad_adm_adm_spam.tpl', 'description' => 'tad_adm_adm_spam.tpl'],
    ['file' => 'tad_adm_adm_phpini.tpl', 'description' => 'tad_adm_adm_phpini.tpl'],
    ['file' => 'tad_adm_adm_backup.tpl', 'description' => 'tad_adm_adm_backup.tpl'],
    ['file' => 'tad_adm_adm_clean.tpl', 'description' => 'tad_adm_adm_clean.tpl'],
    ['file' => 'tad_adm_tn_manager.tpl', 'description' => 'tad_adm_tn_manager.tpl'],
    ['file' => 'tad_adm_adm_xoops.tpl', 'description' => 'tad_adm_adm_xoops.tpl'],
];
