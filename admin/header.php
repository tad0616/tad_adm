<?php
/**
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright    XOOPS Project (https://xoops.org)
 * @license      http://www.fsf.org/copyleft/gpl.html GNU public license
 * @package
 * @since        2.5.0
 * @author
 * @version      $Id $
 **/
include dirname(__DIR__) . '/preloads/autoloader.php';

require_once dirname(dirname(dirname(__DIR__))) . '/include/cp_header.php';

if (!class_exists('XoopsModules\Tadtools\Utility')) {
    $tadtoolsAutoloader = XOOPS_ROOT_PATH . '/modules/tadtools/preloads/autoloader.php';
    if (is_file($tadtoolsAutoloader)) {
        require_once $tadtoolsAutoloader;
    }
}

if (!isset($xoopsUser) || !is_object($xoopsUser) || !$xoopsUser->isAdmin(1)) {
    redirect_header(XOOPS_URL, 3, _NOPERM);
    exit;
}

if (
    'POST' === strtoupper($_SERVER['REQUEST_METHOD'] ?? '')
    && 'ssh_login' === \Xmf\Request::getString('op', '', 'POST')
    && 1 !== \Xmf\Request::getInt('clear_ssh_cache', 0, 'POST')
) {
    \XoopsModules\Tad_adm\OnlineUpgrade::ensure_ssh_cache_key();
}

xoops_loadLanguage('main', $xoopsModule->getVar('dirname'));

if (!isset($xoopsTpl) || !is_object($xoopsTpl)) {
    require_once XOOPS_ROOT_PATH . '/class/template.php';
    $xoopsTpl = new \XoopsTpl();
}

xoops_cp_header();

if ('clean' === \Xmf\Request::getString('tad_adm_tpl')) {
    $xoopsTpl->assign('xo_system_menu', '');
}

// Define Stylesheet and JScript
$xoTheme->addStylesheet('modules/tadtools/css/iconize.css');
$bootstrap = $_SESSION['bootstrap'] ?? '';
$xoTheme->addStylesheet(XOOPS_URL . "/modules/tadtools/css/xoops_adm{$bootstrap}.css");
$xoTheme->addStylesheet('modules/' . $xoopsModule->getVar('dirname') . '/css/module.css');
$xoTheme->addStylesheet('modules/' . $xoopsModule->getVar('dirname') . '/css/admin.css');
//$xoTheme->addScript("browse.php?Frameworks/jquery/jquery.js");
//$xoTheme->addScript("browse.php?modules/" . $xoopsModule->getVar("dirname") . "/js/admin.js");
