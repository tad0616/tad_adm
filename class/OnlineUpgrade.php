<?php

namespace XoopsModules\Tad_adm;

use XoopsModules\Tadtools\EasyResponsiveTabs;
use XoopsModules\Tadtools\FooTable;
use XoopsModules\Tadtools\GLightbox;
use XoopsModules\Tadtools\Utility;
use XoopsModules\Tad_adm\DunZip2;

class OnlineUpgrade
{
    private const SSH_CACHE_COOKIE = 'tad_adm_ssh_key';
    private const SSH_CACHE_TTL    = 1800;

    // 線上安裝／升級連結專用的 token 名稱（網址參數為 TADADM_INSTALL_REQUEST）
    public const INSTALL_TOKEN_NAME = 'TADADM_INSTALL';

    private static $coreUpgrade = false;

    private static $installToken = null;

    //建構函數
    public function __construct()
    {}

    /**
     * 取得線上安裝／升級連結用的 token（同一次請求只產生一個，供整頁連結共用）
     */
    public static function install_token(): string
    {
        if (null === self::$installToken) {
            self::$installToken = '';
            if (isset($GLOBALS['xoopsSecurity']) && is_object($GLOBALS['xoopsSecurity']) && method_exists($GLOBALS['xoopsSecurity'], 'createToken')) {
                self::$installToken = (string) $GLOBALS['xoopsSecurity']->createToken(0, self::INSTALL_TOKEN_NAME);
            }
        }
        return self::$installToken;
    }

    /**
     * 驗證線上安裝／升級連結的 token（GET 連結，驗證後不清除，讓同一頁可連續安裝多個項目）
     * 驗證失敗時導回指定頁面並結束
     */
    public static function require_install_token(string $redirectUrl): void
    {
        $security = $GLOBALS['xoopsSecurity'] ?? null;
        if (is_object($security) && method_exists($security, 'check') && $security->check(false, false, self::INSTALL_TOKEN_NAME)) {
            return;
        }
        redirect_header($redirectUrl, 5, _MA_TADADM_INSTALL_TOKEN_INVALID);
        exit;
    }

    public static function get_adm_config()
    {
        global $xoopsModule, $xoopsModuleConfig;

        if (!is_object($xoopsModule) || 'tad_adm' !== $xoopsModule->dirname()) {
            $TadAmModuleConfig = Utility::getXoopsModuleConfig('tad_adm');
        } else {
            $TadAmModuleConfig = $xoopsModuleConfig;
        }
        return $TadAmModuleConfig;
    }

    //列出所有模組
    public static function list_modules($mode = 'tpl')
    {
        global $xoopsDB, $xoopsTpl, $xoopsConfig, $inSchoolWeb, $xoTheme;

        //取得升級訊息
        $all_mods = self::get_tad_json_info('all2.json');

        // 有設定授權金鑰時，併入限定本站安裝的套件（取得失敗時只顯示公開套件）
        $private_mods = self::get_private_json_info();
        if (is_array($all_mods) && !empty($private_mods)) {
            foreach ($private_mods as $kind => $items) {
                if (!is_array($items)) {
                    continue;
                }
                foreach ($items as $dirname => $data) {
                    $all_mods[$kind][$dirname] = $data;
                }
            }
        }
        Utility::test($all_mods, 'all_mods', 'dd');
        // Utility::dd($all_mods);
        // 已安裝模組
        $mods = $blocks = [];
        $sql  = 'SELECT *
        FROM `' . $xoopsDB->prefix('modules') . '`';
        $result = Utility::query($sql) or Utility::web_error($sql, __FILE__, __LINE__);

        while ($mod = $xoopsDB->fetchArray($result)) {
            $dirname        = $mod['dirname'];
            $mods[$dirname] = $mod;
        }
        $installed_modules = array_keys($mods);

        // 已安裝區塊
        $sql = 'SELECT *
        FROM `' . $xoopsDB->prefix('newblocks') . '`
        WHERE `mid`=0 AND `dirname`!=?
        ORDER BY `side`, `weight`';
        $result = Utility::query($sql, 's', ['']) or Utility::web_error($sql, __FILE__, __LINE__);

        while ($block = $xoopsDB->fetchArray($result)) {
            $dirname          = $block['dirname'];
            $blocks[$dirname] = $block;
        }
        $installed_blocks = array_keys($blocks);

        $all_install = $all_uninstall = [];
        if (is_array($all_mods)) {
            foreach ($all_mods as $kind => $items) {
                if (!is_array($items)) {
                    continue;
                }
                foreach ($items as $dirname => $data) {
                switch ($kind) {
                    case "module":
                        $is_installed = in_array($dirname, $installed_modules) ? true : false;
                        $item         = isset($mods[$dirname]) ? $mods[$dirname] : [];
                        break;

                    case "theme":
                        $is_installed = is_dir(XOOPS_ROOT_PATH . "/themes/{$dirname}") ? true : false;
                        $item         = '';
                        break;

                    case "block":
                        $is_installed = in_array($dirname, $installed_blocks) ? true : false;
                        $item         = isset($blocks[$dirname]) ? $blocks[$dirname] : [];
                        break;

                    case "adm_tpl":
                        $is_installed = is_dir(XOOPS_ROOT_PATH . "/modules/system/themes/{$dirname}") ? true : false;
                        $item         = '';
                        break;

                    case "other":
                        $is_installed = file_exists(XOOPS_ROOT_PATH . "/uploads/module_sn_{$data['module_sn']}.txt") ? true : false;
                        // die(var_dump($is_installed));
                        $item = '';
                        break;
                }

                if ($is_installed) {
                    list($function, $enable, $mod_data)               = self::get_installed($kind, $data, $item);
                    $all_install[$function][$kind][$enable][$dirname] = $mod_data;
                } else {
                    list($function, $mod_data)                 = self::get_uninstall($kind, $data);
                    $all_uninstall[$kind][$function][$dirname] = $mod_data;
                }
                }
            }
        }
        Utility::test($all_install, 'all_install', 'dd');
        // var_dump($all_install['latest']['theme']);
        // var_dump($all_install);
        // var_dump($all_uninstall);
        // exit;
        if ($mode == 'return') {
            return [$all_install, $all_uninstall];
        }

        $xoopsTpl->assign('all_install', $all_install);
        $xoopsTpl->assign('all_uninstall', $all_uninstall);
        $xoopsTpl->assign('theme_set', $xoopsConfig['theme_set']);
        $xoopsTpl->assign('inSchoolWeb', $inSchoolWeb);

        self::render_lightbox('.modulesadmin', '640', '480', true);

        xoops_loadLanguage('main', 'tadtools');
        $xoTheme->addStylesheet('modules/tadtools/sweet-alert/sweet-alert.css');
        $xoTheme->addScript('modules/tadtools/sweet-alert/sweet-alert.js');
        $xoTheme->addScript('modules/tad_adm/js/delete_theme.js');

        if (class_exists(FooTable::class)) {
            $FooTable = new FooTable();
            $FooTable->render();
        }

        $xoopsTpl->assign('jquery', Utility::get_jquery(true));

        if (class_exists(EasyResponsiveTabs::class)) {
            $EasyResponsiveTabs = new EasyResponsiveTabs('#modTab');
            $EasyResponsiveTabs->render();
        }
    }

    /**
     * 依序嘗試以 GLightbox、FancyBox 綁定彈跳視窗；皆不可用時略過，避免舊版 tadtools 造成致命錯誤
     *
     * @param string      $selector
     * @param string      $width
     * @param string|null $height
     * @param bool        $reload
     * @return void
     */
    protected static function render_lightbox($selector, $width = '90%', $height = null, $reload = true)
    {
        global $xoTheme;

        $rendered = false;
        if (class_exists(GLightbox::class)) {
            $lightbox = new GLightbox($selector, $width, $height);
            $lightbox->render($reload);
            $rendered = true;
        } elseif (class_exists('XoopsModules\Tadtools\FancyBox')) {
            $lightbox = new \XoopsModules\Tadtools\FancyBox($selector, $width, $height);
            $lightbox->set_type('iframe');
            $lightbox->render($reload);
            $rendered = true;
        }

        if ($rendered && isset($xoTheme) && is_object($xoTheme)) {
            $fallbackConfig = json_encode([
                'selector'   => (string) $selector,
                'blockedMsg' => defined('_MA_TADADM_IFRAME_BLOCKED_MSG') ? _MA_TADADM_IFRAME_BLOCKED_MSG : '',
                'openBtn'    => defined('_MA_TADADM_OPEN_IN_NEW_TAB') ? _MA_TADADM_OPEN_IN_NEW_TAB : 'Open in new tab',
                'closeBtn'   => defined('_MA_TADADM_CLOSE') ? _MA_TADADM_CLOSE : 'Close',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $xoTheme->addScript('', null, "window.tadAdmIframeFallbackConfig = {$fallbackConfig};");
            $xoTheme->addScript('modules/tad_adm/js/iframe_fallback.js?v=2026120401');
        }
    }

    //列出所有XOOPS升級資訊
    public static function list_xoops($mode = "tpl")
    {
        global $xoopsTpl;
        //取得升級訊息
        $xoops_patch = self::get_tad_json_info('xoops.json');

        // die(var_dump($mod));
        // $xoops_patch[1]["xoops_sn"]          = "6";
        // $xoops_patch[1]["xoops_title"]       = "BootStrap4升級";
        // $xoops_patch[1]["xoops_version"]     = "2.59";
        // $xoops_patch[1]["xoops_status"]      = "Release";
        // $xoops_patch[1]["xoops_type"]        = "patch";
        // $xoops_patch[1]["php_min_version"]   = "5.37";
        // $xoops_patch[1]["php_max_version"]   = "0";
        // $xoops_patch[1]["xoops_min_version"] = "2.59";
        // $xoops_patch[1]["xoops_install"]     = "Patch檔無法單獨安裝，僅供升級使用。";
        // $xoops_patch[1]["xoops_update"]      = "請完整備份檔案及資料庫內容。";
        // $xoops_patch[1]["xoops_date"]  = 1546316860;
        // $xoops_patch[1]["xoops_count"] = "0";
        // $xoops_patch[1]["file_link"]   = "https://campus-xoops.tn.edu.tw/uploads/tad_modules/file/bs4_upgrade.zip";

        //後台部份
        $all_patch = $all_upgrade = [];
        if (is_array($xoops_patch)) {
            foreach ($xoops_patch as $k => $xoops) {
                if (!is_array($xoops) || !isset($xoops['xoops_type'])) {
                    continue;
                }
                $type                          = $xoops['xoops_type'];
                list($function, $mod_data)     = self::get_patch($type, $xoops);
                $all_patch[$type][$function][] = $mod_data;
            }
        }
        // Utility::dd($all_patch);
        $xoopsTpl->assign('all_patch', $all_patch);
        $xoopsTpl->assign('time_limit_warning', self::check_time_limit_warning());

        if (class_exists(FooTable::class)) {
            $FooTable = new FooTable();
            $FooTable->render();
        }

        self::render_lightbox('.modulesadmin', '90%', null, true);

        $xoopsTpl->assign('jquery', Utility::get_jquery(true));

        if (class_exists(EasyResponsiveTabs::class)) {
            $EasyResponsiveTabs = new EasyResponsiveTabs('#xoopsTab');
            $EasyResponsiveTabs->render();
        }
    }

    //取得系統的升級或修補檔
    public static function get_patch($type, $data)
    {
        global $xoopsDB, $xoopsConfig;

        $item = [];

        $status                      = self::version_status('', $data, '', $type);
        list($background, $function) = self::get_patch_status($status);

        $item = $data;

        $item['status']     = $status;
        $item['function']   = $function;
        $item['background'] = $background;
        $item['xoops_date'] = date('Y-m-d H:i:s', $data['xoops_date']);

        $item_data[] = $function;
        $item_data[] = $item;

        return $item_data;
    }

    //取得升級訊息
    public static function get_tad_json_info($json = 'all.json')
    {
        $TadAmModuleConfig = self::get_adm_config();
        $source            = empty($TadAmModuleConfig['source']) ? 'https://campus-xoops.tn.edu.tw' : $TadAmModuleConfig['source'];
        $url               = "{$source}/uploads/tad_modules/{$json}";
        $error             = '';
        if (function_exists('curl_init')) {
            $ch      = curl_init();
            $timeout = 5;

            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            $data = curl_exec($ch);
            if ($data === false) {
                $error = '<br>Curl error (' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '):' . curl_errno($ch) . ' ' . htmlspecialchars(curl_error($ch), ENT_QUOTES, 'UTF-8');
            }
            unset($ch);
        } elseif (function_exists('file_get_contents')) {
            $data = file_get_contents($url);
        } else {
            $handle = fopen($url, "rb");
            $data   = stream_get_contents($handle);
            fclose($handle);
        }

        if (empty($data)) {
            redirect_header("index.php", 3, _MA_TADADM_FAILED_TO_GET_JSON . $error);
        }

        $mod = json_decode($data, true);
        return $mod;
    }

    /**
     * 取得限定本站安裝的套件清單（需在偏好設定填入授權金鑰）
     */
    public static function get_private_json_info(): array
    {
        $result = self::private_request('list');
        if (null === $result) {
            return [];
        }
        $mods = json_decode($result['body'], true);
        return is_array($mods) ? $mods : [];
    }

    /**
     * 是否為限定網站安裝套件的下載網址，是的話回傳 update_sn
     */
    private static function private_download_sn(string $url, string $source): int
    {
        $source = rtrim('' !== $source ? $source : 'https://campus-xoops.tn.edu.tw', '/');
        $prefix = $source . '/modules/tad_modules/private.php?op=download&update_sn=';
        if (0 === strpos($url, $prefix) && preg_match('/^[1-9][0-9]{0,9}$/D', substr($url, strlen($prefix)))) {
            return (int) substr($url, strlen($prefix));
        }
        return 0;
    }

    /**
     * 以授權金鑰簽章後向來源站的 private.php 送出請求
     * 金鑰不會被送出，只送出 HMAC-SHA256 簽章
     * @return array|null ['body' => string, 'sha256' => string]，失敗回傳 null
     */
    private static function private_request(string $op, int $update_sn = 0): ?array
    {
        $TadAmModuleConfig = self::get_adm_config();
        $key               = trim((string) ($TadAmModuleConfig['site_key'] ?? ''));
        if ('' === $key || !function_exists('curl_init')) {
            return null;
        }
        $source = rtrim(empty($TadAmModuleConfig['source']) ? 'https://campus-xoops.tn.edu.tw' : $TadAmModuleConfig['source'], '/');
        $site   = XOOPS_URL;
        $ts     = (string) time();
        $sig    = hash_hmac('sha256', "{$op}\n{$site}\n{$ts}\n{$update_sn}", $key);

        $sha256 = '';
        $ch     = curl_init();
        self::apply_curl_ssl_options($ch);
        curl_setopt($ch, CURLOPT_URL, "{$source}/modules/tad_modules/private.php");
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['op' => $op, 'site' => $site, 'ts' => $ts, 'update_sn' => $update_sn, 'sig' => $sig]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 'download' === $op ? 300 : 15);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, $header) use (&$sha256) {
            if (0 === stripos($header, 'X-Package-Sha256:')) {
                $sha256 = strtolower(trim(substr($header, 17)));
            }
            return strlen($header);
        });
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if (false === $body || 200 !== $code) {
            if ('list' !== $op || 403 === $code) {
                error_log("[tad_adm] private request failed: op={$op} update_sn={$update_sn} http={$code}");
            }
            return null;
        }
        return ['body' => (string) $body, 'sha256' => $sha256];
    }

    public static function get_installed_status($status)
    {
        if ($status == "ok") {
            $info[] = 'rgb(255, 226, 226)';
            $info[] = 'upgrade';
        } elseif ($status == "latest") {
            $info[] = 'rgb(248, 255, 240)';
            $info[] = 'latest';
        } else {
            $info[] = 'rgb(222, 222, 222)';
            $info[] = 'unable';
        }
        return $info;
    }

    public static function get_uninstall_status($status)
    {
        if ($status == "ok") {
            $info[] = 'rgb(255, 255, 255)';
            $info[] = 'install';
        } else {
            $info[] = 'rgb(222, 222, 222)';
            $info[] = 'unable';
        }
        return $info;
    }

    public static function get_patch_status($status)
    {
        if ($status == "ok") {
            $info[] = 'rgb(226, 226, 255)';
            $info[] = 'upgrade';
        } elseif ($status == "latest") {
            $info[] = 'rgb(248, 255, 240)';
            $info[] = 'latest';
        } else {
            $info[] = 'rgb(222, 222, 222)';
            $info[] = 'unable';
        }
        return $info;
    }

    //已安裝模組部份
    public static function get_installed($kind, $data, $db_data)
    {
        global $xoopsConfig;
        $dirname = $data['dirname'];
        $item    = [];
        $path    = '';

        switch ($kind) {
            case "module":
                foreach ($db_data as $k => $v) {
                    $$k = $v;
                }
                $int_new_version = Utility::get_version('module', $data['new_version'], $dirname);
                $int_version     = Utility::get_version('module', $version, $dirname);
                $path            = XOOPS_ROOT_PATH . "/modules/{$dirname}";
                $enable          = $isactive;
                $is_link         = is_link($path);

                $item['mid']             = $mid;
                $item['hasmain']         = $hasmain ? _MA_TADADM_1 : _MA_TADADM_0;
                $item['hasadmin']        = $hasadmin ? _MA_TADADM_1 : _MA_TADADM_0;
                $item['hassearch']       = $hassearch ? _MA_TADADM_1 : _MA_TADADM_0;
                $item['hasconfig']       = $hasconfig ? _MA_TADADM_1 : _MA_TADADM_0;
                $item['hascomments']     = $hascomments ? _MA_TADADM_1 : _MA_TADADM_0;
                $item['hasnotification'] = $hasnotification ? _MA_TADADM_1 : _MA_TADADM_0;

                break;

            case "theme":
                $path = XOOPS_ROOT_PATH . "/themes/{$dirname}";

                $int_new_version = Utility::get_version('theme', $data['new_version'], $dirname);
                $int_version     = Utility::get_version('theme', null, $dirname);
                // $int_version = Utility::get_theme_version($dirname);
                $last_update = file_exists("{$path}/theme.ini") ? filemtime("{$path}/theme.ini") : '';
                $enable      = in_array($dirname, $xoopsConfig['theme_set_allowed']) ? 1 : 0;
                $is_link     = is_link($path);
                break;

            case "block":
                $int_new_version = Utility::get_version('block', $data['new_version']);
                $int_version     = '';
                $last_update     = $db_data['last_modified'];
                $enable          = $db_data['visible'];
                $is_link         = false;
                break;

            case "adm_tpl":
                $path = XOOPS_ROOT_PATH . "/modules/system/themes/{$dirname}";

                $int_new_version = Utility::get_version('adm_tpl', $data['new_version']);
                $int_version     = Utility::get_version('adm_tpl', '', $dirname);
                $last_update     = file_exists("{$path}/version.txt") ? filemtime("{$path}/version.txt") : '';
                $enable          = $dirname == $xoopsConfig['cpanel'] ? 1 : 0;
                $is_link         = is_link($path);
                break;

            case "other":
                $int_new_version = Utility::get_version('other', $data['new_version']);
                $int_version     = '';
                $other_file      = XOOPS_ROOT_PATH . "/uploads/module_sn_{$data['module_sn']}.txt";
                $last_update     = is_file($other_file) ? file_get_contents($other_file) : '';
                $enable          = 1;
                $is_link         = false;
                break;
        }

        $status                      = self::version_status($int_version, $data, $dirname, $data['kind'], $last_update);
        list($background, $function) = self::get_installed_status($status);

        $rc = ($data['new_status_version']) ? " {$data['new_status']}{$data['new_status_version']}" : '';

        $item['name']       = $data['module_title'];
        $item['dirname']    = $dirname;
        $item['descript']   = preg_replace('/\s\s+/', '<br>', trim((string) ($data['update_descript'] ?? '')));
        $item['update_sn']  = $data['update_sn'];
        $item['module_sn']  = $data['module_sn'];
        $item['file_link']  = $data['file_link'];
        $item['kind']       = $data['kind'];
        $item['status']     = $status;
        $item['function']   = $function;
        $item['background'] = $background;
        // $item['new_version'] = ($data['new_version']) ? $data['new_version'] . $rc : '';
        $item['new_version']     = ($data['new_version']) ? Utility::version_format($data['kind'], $int_new_version) . $rc : '';
        $item['new_last_update'] = ($data['new_last_update']) ? date('Y-m-d H:i', $data['new_last_update']) : '';
        $item['logo']            = $data['logo'];
        $item['logo_thumb']      = $data['logo_thumb'];

        $item['now_version'] = Utility::version_format($data['kind'], $int_version);
        // $item['now_version'] = $int_version;
        $item['last_update'] = date('Y-m-d H:i', (int) $last_update);

        if (file_exists($path)) {
            $owner = self::getpwuid($path);
            $group = self::getgrgid($path);
            $item['fileowner'] = is_array($owner) ? (string) ($owner['name'] ?? '') : (string) $owner;
            $item['filegroup'] = is_array($group) ? (string) ($group['name'] ?? '') : (string) $group;
            $item['fileperms'] = mb_substr(sprintf('%o', fileperms($path)), -4);
        } else {
            $item['fileowner'] = $item['filegroup'] = $item['fileperms'] = '';
        }
        $item['is_link'] = $is_link;
        $item['enable']  = $enable;

        $item_data[] = $function;
        $item_data[] = $enable;
        $item_data[] = $item;
        // if($kind=="other")die(print_r($item_data));
        return $item_data;
    }

    // 檢查模組目錄是否存在且為有效的軟連結（供集中式平台安裝前檢查）
    public static function has_module_symlink(string $dirname): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $dirname)) {
            return false;
        }
        $path = XOOPS_ROOT_PATH . "/modules/{$dirname}";

        return is_link($path) && is_file("{$path}/xoops_version.php");
    }

    //未安裝模組
    public static function get_uninstall($kind, $data)
    {
        global $inSchoolWeb;

        $status = self::version_status('', $data, $data['dirname'], $data['kind']);
        if ('ok' === $status && $inSchoolWeb && 'module' === $kind && !self::has_module_symlink((string) $data['dirname'])) {
            $status = _MA_TADADM_SCHOOLWEB_NO_SYMLINK;
        }
        list($background, $function) = self::get_uninstall_status($status);
        $rc                          = ($data['new_status_version']) ? " {$data['new_status']}{$data['new_status_version']}" : '';

        $item['name']            = $data['module_title'];
        $item['dirname']         = $data['dirname'];
        $item['descript']        = nl2br(trim((string) ($data['module_descript'] ?? '')));
        $item['update_sn']       = $data['update_sn'];
        $item['module_sn']       = $data['module_sn'];
        $item['file_link']       = $data['file_link'];
        $item['kind']            = $kind            = $data['kind'];
        $item['status']          = $status;
        $item['function']        = $function;
        $item['background']      = $background;
        $item['logo']            = $data['logo'];
        $item['logo_thumb']      = $data['logo_thumb'];
        $item['new_version']     = ($data['new_version']) ? $data['new_version'] . $rc : '';
        $item['new_last_update'] = ($data['new_last_update']) ? date('Y-m-d H:i', $data['new_last_update']) : '';
        // 與已安裝項目共用 sub_modules_list.tpl，補齊未安裝時沒有的欄位
        $item['mid']         = '';
        $item['now_version'] = '';
        $item['last_update'] = '';
        $item['fileowner']   = $item['filegroup']   = $item['fileperms']   = '';
        $item['is_link']     = false;
        $item['enable']      = 0;

        $item_data[] = $function;
        $item_data[] = $item;

        return $item_data;
    }

    // 判斷目前的版本和網上的版本及各種相依條件
    public static function version_status($now_version, $mod_data, $dirname = '', $type = 'module', $last_update = '')
    {
        $debug = isset($_GET['debug']) ? $_GET['debug'] : 0;

        if ($debug == 1) {
            echo "<h5>{$type}-{$dirname}</h5>";
        }

        $mod_data['new_version']       = isset($mod_data['new_version']) ? $mod_data['new_version'] : '';
        $mod_data['xoops_version']     = isset($mod_data['xoops_version']) ? $mod_data['xoops_version'] : '';
        $mod_data['xoops_min_version'] = isset($mod_data['xoops_min_version']) ? $mod_data['xoops_min_version'] : '';
        $mod_data['php_min_version']   = isset($mod_data['php_min_version']) ? $mod_data['php_min_version'] : '';
        $mod_data['php_max_version']   = isset($mod_data['php_max_version']) ? $mod_data['php_max_version'] : '';
        $mod_data['tadtools_version']  = isset($mod_data['tadtools_version']) ? $mod_data['tadtools_version'] : '';
        // 20511
        $my_xoops_version     = Utility::get_version('xoops');
        $my_php_version       = Utility::get_version('php');
        $now_version          = empty($now_version) ? Utility::get_version($type, $now_version, $dirname) : $now_version;
        $new_version          = Utility::get_version($type, $mod_data['new_version'], $dirname);
        $xoops_version        = Utility::get_version('xoops', $mod_data['xoops_version']);
        $xoops_min_version    = Utility::get_version('xoops', $mod_data['xoops_min_version']);
        $php_min_version      = Utility::get_version('php', $mod_data["php_min_version"]);
        $php_max_version      = Utility::get_version('php', $mod_data['php_max_version']);
        $min_tadtools_version = Utility::get_version('module', $mod_data['tadtools_version'], 'tadtools');
        $now_tadtools_version = Utility::get_version('module', '', 'tadtools');

        $chk_file            = '';
        $now_mod_last_update = 0;
        if ($type == "upgrade") {
            $filemtime           = file_exists(XOOPS_ROOT_PATH . "/mainfile.php") ? filemtime(XOOPS_ROOT_PATH . "/mainfile.php") : 0;
            $now_mod_last_update = $last_update ? $last_update : $filemtime;
            $new_mod_last_update = $mod_data['xoops_date'];
            $chk_file            = XOOPS_ROOT_PATH . "/uploads/xoops_sn_{$mod_data['xoops_sn']}.txt";
        } elseif ($type == "patch") {
            $now_mod_last_update = 0;
            $new_mod_last_update = $mod_data['xoops_date'];
            $chk_file            = XOOPS_ROOT_PATH . "/uploads/xoops_sn_{$mod_data['xoops_sn']}.txt";
        } elseif ($type == "theme") {
            $filemtime           = file_exists(XOOPS_ROOT_PATH . "/themes/{$dirname}/theme.ini") ? filemtime(XOOPS_ROOT_PATH . "/themes/{$dirname}/theme.ini") : 0;
            $now_mod_last_update = $last_update ? $last_update : $filemtime;
            $new_mod_last_update = $mod_data['new_last_update'];
        } elseif ($type == "adm_tpl") {
            $filemtime           = file_exists(XOOPS_ROOT_PATH . "/modules/system/themes/{$dirname}/version.txt") ? filemtime(XOOPS_ROOT_PATH . "/modules/system/themes/{$dirname}/version.txt") : 0;
            $now_mod_last_update = $last_update ? $last_update : $filemtime;
            $new_mod_last_update = $mod_data['new_last_update'];
        } elseif ($type == "block") {
            $now_mod_last_update = $last_update;
            $new_mod_last_update = $mod_data['new_last_update'];
        } elseif ($type == "other") {
            if (\file_exists(XOOPS_ROOT_PATH . "/uploads/module_sn_{$mod_data['module_sn']}.txt")) {
                $now_mod_last_update = strtotime(file_get_contents(XOOPS_ROOT_PATH . "/uploads/module_sn_{$mod_data['module_sn']}.txt"));
            }
            $new_mod_last_update = $mod_data['new_last_update'];
        } else {
            $filemtime           = file_exists(XOOPS_ROOT_PATH . "/modules/{$dirname}/xoops_version.php") ? filemtime(XOOPS_ROOT_PATH . "/modules/{$dirname}/xoops_version.php") : 0;
            $now_mod_last_update = $last_update ? $last_update : $filemtime;
            $new_mod_last_update = $mod_data['new_last_update'];
        }

        $status = '';
        if (!empty($mod_data['php_min_version']) and $my_php_version < $php_min_version) {
            $status = 'PHP ' . _MA_TADADM_VERSION . _MA_TADADM_LOWER . ($mod_data['php_min_version']) . _MA_TADADM_UNABLE_UPGRADE;
            if ($debug == 1) {
                echo "<div>php_min_version: $my_php_version < $php_min_version</div>";
            }
        } elseif (!empty($mod_data['php_max_version']) and $my_php_version > $php_max_version) {
            $status = 'PHP ' . _MA_TADADM_VERSION . _MA_TADADM_HIGHER . ($mod_data['php_max_version']) . _MA_TADADM_UNABLE_UPGRADE;
            if ($debug == 1) {
                echo "<div>my_php_version: $my_php_version > $php_max_version</div>";
            }
        } elseif (!empty($mod_data['xoops_min_version']) and $my_xoops_version < $xoops_min_version) {
            $status = 'XOOPS ' . _MA_TADADM_VERSION . _MA_TADADM_LOWER . ($mod_data['xoops_min_version']) . _MA_TADADM_UNABLE_UPGRADE;
            if ($debug == 1) {
                echo "<div>xoops_min_version: $my_xoops_version < $xoops_min_version</div>";
            }
        } elseif (!empty($mod_data['xoops_version']) and $my_xoops_version > $xoops_version) {
            $status = 'XOOPS ' . _MA_TADADM_VERSION . _MA_TADADM_HIGHER . ($mod_data['xoops_version']) . _MA_TADADM_NONEED_UPGRADE;
            if ($debug == 1) {
                echo "<div>xoops_max_version: $my_xoops_version > $xoops_version</div>";
            }
        } elseif (!empty($mod_data['xoops_version']) and $my_xoops_version == $xoops_version) {
            $status = 'XOOPS ' . _MA_TADADM_VERSION . _MA_TADADM_EQUAL . ($mod_data['xoops_version']) . _MA_TADADM_NONEED_UPGRADE;
            if ($debug == 1) {
                echo "<div>xoops=version: $my_xoops_version == $xoops_version</div>";
            }
        } elseif (!empty($mod_data['tadtools_version']) and $now_tadtools_version < $min_tadtools_version) {
            $status = 'Tadtools ' . _MA_TADADM_VERSION . _MA_TADADM_LOWER . ($mod_data['tadtools_version']) . _MA_TADADM_UNABLE_UPGRADE;
            if ($debug == 1) {
                echo "<div>Tadtools: $now_tadtools_version < $min_tadtools_version</div>";
            }
        } elseif (!empty($chk_file) and file_exists($chk_file)) {
            $status = _MA_TADADM_PATCH_INSTALLED;
            if ($debug == 1) {
                echo "<div>file exist: $chk_file</div>";
            }
        } else {
            if ($debug == 1) {
                $now_last_update = date("Y-m-d H:i:s", $now_mod_last_update);
                $new_last_update = date("Y-m-d H:i:s", $new_mod_last_update);
            }

            if ($type == "block" or $type == "upgrade" or $type == "patch" or $type == "other") {
                $status = ($now_mod_last_update < $new_mod_last_update) ? 'ok' : 'latest';

                if ($debug == 1) {
                    echo "<div>date: $status ($now_last_update < $new_last_update)</div>";
                }
            } else {
                $status = (($now_version < $new_version) or ($now_mod_last_update < $new_mod_last_update)) ? 'ok' : 'latest';

                if ($debug == 1) {
                    echo "<div>date: $status ($now_version < $new_version) or ($now_last_update < $new_last_update)</div>";
                }
            }
        }
        return $status;
    }

    public static function get_act_op($act)
    {
        $act_op = '';
        $act    = (string) $act;
        if (strpos($act, 'install') !== false) {
            $act_op = "install";
        } elseif (strpos($act, 'update') !== false) {
            $act_op = "update";
        } elseif (strpos($act, 'upgrade') !== false) {
            $act_op = "update";
        } elseif (strpos($act, 'delete') !== false) {
            $act_op = "delete";
        }
        return $act_op;
    }

    //安裝套件
    public static function to_do($file_link = '', $dirname = '', $act = 'install_module', $update_sn = '')
    {
        global $xoopsTpl, $inSchoolWeb, $xoopsConfig;
        //從 act 判斷目前要執行什麼動作
        $op = self::get_act_op($act);
        if (empty($file_link) and ('install' === $op or 'update' === $op)) {
            header("location:{$_SERVER['PHP_SELF']}");
            exit;
        }

        // 偵測工作目錄及已存在的套件目標是否可寫入
        $work_dir    = self::get_work_dir($act);
        $is_writable = is_writable(XOOPS_ROOT_PATH . "/{$work_dir}/") && !\Xmf\Request::getInt('force_ssh');
        $ssh_message = '';
        if ('delete_theme' === $act && ($inSchoolWeb || $dirname === $xoopsConfig['theme_set'])) {
            redirect_header('main.php', 3, _MA_TADADM_THEME_DELETE_FAIL);
        }
        if ('install_module' === $act && $inSchoolWeb && !self::has_module_symlink((string) $dirname)) {
            redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_SCHOOLWEB_INSTALL_BLOCKED, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
        }
        if ('delete_theme' === $act && !$is_writable && !\Xmf\Request::getInt('force_ssh')) {
            $scan = ['count' => 1, 'paths' => [XOOPS_ROOT_PATH . '/themes'], 'user' => UpgradeManifest::php_user()];
            $ssh_message = self::theme_delete_preflight_message($scan);
        }
        if ($is_writable && in_array($act, ['upgrade_module', 'upgrade_theme', 'upgrade_adm_tpl', 'install_module', 'install_theme', 'install_adm_tpl'], true)
            && preg_match('/^[a-zA-Z0-9_-]+$/D', $dirname)) {
            $target = XOOPS_ROOT_PATH . "/{$work_dir}/{$dirname}";
            if (file_exists($target) && !is_writable($target)) {
                $is_writable = false;
                $scan = ['count' => 1, 'paths' => [$target], 'user' => UpgradeManifest::php_user()];
                $ssh_message = self::preflight_message($scan);
            }
        }

        //若是可以寫入
        if ($is_writable or $inSchoolWeb) {
            self::next_to_do($file_link, $dirname, $work_dir, $update_sn, $act);
        } else {
            self::package_ssh_form($file_link, $dirname, $act, $update_sn, $ssh_message);
        }
    }

    private static function package_ssh_form($file_link, $dirname, $act, $update_sn, string $message = ''): void
    {
        global $xoopsTpl;

        $xoopsTpl->assign('action', 'main.php');
        $xoopsTpl->assign('now_op', 'login_form');
        $xoopsTpl->assign('dirname', $dirname);
        $xoopsTpl->assign('act', $act);
        $xoopsTpl->assign('update_sn', $update_sn);
        $xoopsTpl->assign('file_link', $file_link);
        $xoopsTpl->assign('ssh_preflight_message', $message);
        $xoopsTpl->assign('tad_adm_ssh_host', $_SESSION['tad_adm_ssh_host'] ?? ($_SERVER['SERVER_ADDR'] ?? '127.0.0.1'));
        $xoopsTpl->assign('tad_adm_ssh_id', $_SESSION['tad_adm_ssh_id'] ?? '');
        $xoopsTpl->assign('tad_adm_ssh_passwd', '');
        $xoopsTpl->assign('has_cached_ssh_passwd', self::has_cached_ssh_password());
        $xoopsTpl->assign('token_html', isset($GLOBALS['xoopsSecurity']) && is_object($GLOBALS['xoopsSecurity']) ? $GLOBALS['xoopsSecurity']->getTokenHTML() : '');
    }

    public static function update_allowed($theme, $val)
    {
        global $xoopsConfig, $xoopsDB;

        if ($val) {
            list($bootstrap_color, $theme_kind) = get_theme_color($theme);
            $xoopsConfig['theme_set_allowed'][] = $theme;
            $theme_set_allowed                  = serialize($xoopsConfig['theme_set_allowed']);

            $sql = 'UPDATE `' . $xoopsDB->prefix('config') . '`
            SET `conf_value` = ?
            WHERE `conf_name` = ?';
            Utility::query($sql, 'ss', [$theme_set_allowed, 'theme_set_allowed']) or Utility::web_error($sql, __FILE__, __LINE__);

            $sql = 'INSERT INTO `' . $xoopsDB->prefix('tadtools_setup') . '`
            (`tt_theme`, `tt_use_bootstrap`, `tt_bootstrap_color`, `tt_theme_kind`)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            `tt_use_bootstrap` = ?,
            `tt_bootstrap_color` = ?,
            `tt_theme_kind` = ?';
            Utility::query($sql, 'sssssss', [$theme, '0', $bootstrap_color, $theme_kind, '0', $bootstrap_color, $theme_kind])
            or redirect_header($_SERVER['PHP_SELF'], 3, $xoopsDB->error());
        } else {
            $array             = array_diff($xoopsConfig['theme_set_allowed'], [$theme]);
            $theme_set_allowed = serialize($array);

            $sql = 'UPDATE `' . $xoopsDB->prefix('config') . '`
            SET `conf_value` = ?
            WHERE `conf_name` = ?';
            Utility::query($sql, 'ss', [$theme_set_allowed, 'theme_set_allowed']) or Utility::web_error($sql, __FILE__, __LINE__);

            $sql = 'DELETE FROM `' . $xoopsDB->prefix('tadtools_setup') . '`
            WHERE `tt_theme` = ?';
            Utility::query($sql, 's', [$theme]) or redirect_header($_SERVER['PHP_SELF'], 3, $xoopsDB->error());
        }
    }

    public static function add_adm_tpl_config($theme)
    {
        global $xoopsConfig, $xoopsDB;
        if ($xoopsConfig['cpanel'] != $theme) {
            $sql = 'UPDATE `' . $xoopsDB->prefix('config') . '`
            SET `conf_value` = ?
            WHERE `conf_name` = ?';
            Utility::query($sql, 'ss', [$theme, 'cpanel']) or Utility::web_error($sql, __FILE__, __LINE__);
        }
    }

    public static function next_to_do($file_link = '', $dirname = '', $work_dir = '', $update_sn = '', $act = '', $ssh = '')
    {
        global $inSchoolWeb, $xoopsConfig;

        $op = self::get_act_op($act);

        if ('install_theme' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                self::update_allowed($dirname, 1);
                redirect_header('main.php', 3, sprintf(_MA_TADADM_THEME_INSTALL_OK, $dirname));
            }
        } elseif ('upgrade_theme' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                self::update_allowed($dirname, 1);
                redirect_header('main.php', 3, _MA_TADADM_THEME_UPDATE_OK);
            }
        } elseif ('delete_theme' === $act) {
            $deleted = !$inSchoolWeb && $dirname !== $xoopsConfig['theme_set'] ? self::delete_theme($dirname, $ssh) : false;
            if (null === $deleted) {
                return;
            }
            if ($deleted) {
                self::update_allowed($dirname, 0);
                if ('clean' === \Xmf\Request::getString('tad_adm_tpl')) {
                    global $xoopsTpl;
                    $xoopsTpl->assign('now_op', 'theme_delete_complete');
                    $xoopsTpl->assign('deleted_theme', $dirname);
                    return;
                }
                redirect_header('main.php', 3, XOOPS_ROOT_PATH . "/{$work_dir}/{$dirname}" . _MA_TADADM_THEME_DELETE_OK);
            } else {
                $xoopsConfig['redirect_message_ajax'] = 0;
                redirect_header('main.php', 15, htmlspecialchars(XOOPS_ROOT_PATH . "/{$work_dir}/{$dirname}", ENT_QUOTES) . _MA_TADADM_THEME_DELETE_FAIL);
            }
        } elseif ('install_adm_tpl' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                self::add_adm_tpl_config($dirname);
                redirect_header($_SERVER['PHP_SELF'] . '?op=list_all_modules&tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_ADM_TPL_INSTALL_OK, $dirname));
            }
        } elseif ('upgrade_adm_tpl' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                self::add_adm_tpl_config($dirname);
                redirect_header($_SERVER['PHP_SELF'] . '?op=list_all_modules&tad_adm_tpl=clean', 3, _MA_TADADM_ADM_TPL_UPDATE_OK);
            }
        } elseif ('install_module' === $act) {
            if ($inSchoolWeb && !self::has_module_symlink((string) $dirname)) {
                redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_SCHOOLWEB_INSTALL_BLOCKED, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
            }
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $dirname) || !is_file(XOOPS_ROOT_PATH . "/modules/{$dirname}/xoops_version.php")) {
                    redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
                }
                header('location:' . XOOPS_URL . "/modules/system/admin.php?fct=modulesadmin&op={$op}&module=" . rawurlencode($dirname) . '&tad_adm_tpl=clean');
                exit;
            }
        } elseif ('upgrade_module' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act)) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $dirname)) {
                    redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
                }
                header('location:' . XOOPS_URL . "/modules/system/admin.php?fct=modulesadmin&op={$op}&module=" . rawurlencode($dirname) . '&tad_adm_tpl=clean');
                exit;
            }
        } elseif ('install_other' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh)) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $dirname)) {
                    redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
                }
                header('location:' . XOOPS_URL . "/modules/system/admin.php?fct=modulesadmin&op={$op}&module=" . rawurlencode($dirname) . '&tad_adm_tpl=clean');
                exit;
            }
        } elseif ('upgrade_other' === $act) {
            if ($inSchoolWeb or self::get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh)) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $dirname)) {
                    redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars((string) $dirname, ENT_QUOTES, 'UTF-8')));
                }
                header('location:' . XOOPS_URL . "/modules/system/admin.php?fct=modulesadmin&op={$op}&module=" . rawurlencode($dirname) . '&tad_adm_tpl=clean');
                exit;
            }
        }
    }

    //安裝套件
    public static function to_up($file_link = '', $act = 'patch', $xoops_sn = '')
    {
        global $xoopsTpl;

        if (empty($file_link)) {
            header("location:{$_SERVER['PHP_SELF']}");
            exit;
        }

        $is_writable = is_writable(XOOPS_ROOT_PATH) && is_writable(XOOPS_ROOT_PATH . '/uploads') && !\Xmf\Request::getInt('force_ssh');

        //若是可以寫入
        if ($is_writable) {
            self::next_to_up($file_link, $xoops_sn, $act);
        } else {
            self::xoops_ssh_form($file_link, $xoops_sn, $act);
        }
    }

    private static function xoops_ssh_form($file_link, $xoops_sn, $act, string $message = ''): void
    {
        global $xoopsTpl;

        if (!UpgradeProgress::resumeSession()) {
            $message .= '<br>' . _MA_TADADM_SESSION_RESTORE_FAIL;
        }
        if ('upgrade' === $act) {
            $timeLimitWarn = self::check_time_limit_warning();
            if ('' !== $timeLimitWarn) {
                $message = '' === $message ? $timeLimitWarn : ($message . '<hr>' . $timeLimitWarn);
            }
        }
        $xoopsTpl->assign('action', 'xoops.php');
        $xoopsTpl->assign('now_op', 'login_form');
        $xoopsTpl->assign('dirname', '');
        $xoopsTpl->assign('act', $act);
        $xoopsTpl->assign('xoops_sn', $xoops_sn);
        $xoopsTpl->assign('file_link', $file_link);
        $xoopsTpl->assign('ssh_preflight_message', $message);
        $xoopsTpl->assign('upgrade_progress_token', \Xmf\Request::getString('upgrade_progress_token'));
        $xoopsTpl->assign('tad_adm_ssh_host', $_SESSION['tad_adm_ssh_host'] ?? ($_SERVER['SERVER_ADDR'] ?? '127.0.0.1'));
        $xoopsTpl->assign('tad_adm_ssh_id', $_SESSION['tad_adm_ssh_id'] ?? '');
        $xoopsTpl->assign('tad_adm_ssh_passwd', '');
        $xoopsTpl->assign('has_cached_ssh_passwd', self::has_cached_ssh_password());
        $xoopsTpl->assign('token_html', isset($GLOBALS['xoopsSecurity']) && is_object($GLOBALS['xoopsSecurity']) ? $GLOBALS['xoopsSecurity']->getTokenHTML() : '');
    }

    public static function next_to_up($file_link = '', $xoops_sn = '', $act = '', $ssh = '')
    {
        if ('patch' === $act) {
            if (self::get_upgrade_file($file_link, 'patch', $xoops_sn, $ssh)) {
                self::redirect_after_progress('xoops.php', 3, _MA_TADADM_PATCH_OK);
            }
        } elseif ('upgrade' === $act) {
            if (self::get_upgrade_file($file_link, 'upgrade', $xoops_sn, $ssh)) {
                self::upgrade_redirect('xoops.php', 3, _MA_TADADM_UPGRADE_OK, true);
            }
        }
    }

    //取得XOOPS升級或補釘
    public static function delete_theme($theme, $ssh = null)
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $theme)) {
            return false;
        }
        $path = XOOPS_ROOT_PATH . '/themes/' . $theme;
        if (!is_dir($path) || is_link($path)) {
            return false;
        }
        if ($ssh) {
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_DELETING', 'Deleting...'));
            self::run_ssh_command($ssh, 'rm -rf -- ' . escapeshellarg($path) . ' 2>&1', $_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', _MA_TADADM_THEME_DELETE_SSH_FAIL);
            UpgradeProgress::resumeSession();
        } else {
            $scan = ['count' => 0, 'paths' => [], 'seen' => [], 'user' => UpgradeManifest::php_user(), 'root' => XOOPS_ROOT_PATH];
            self::scan_theme_delete($path, $scan);
            if ($scan['count'] > 0) {
                self::package_ssh_form('', $theme, 'delete_theme', '', self::theme_delete_preflight_message($scan));
                return null;
            }
            $failed = [];
            self::remove_theme_tree($path, $failed);
            if ($failed) {
                global $xoopsConfig;
                $xoopsConfig['redirect_message_ajax'] = 0;
                redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 30, sprintf(_MA_TADADM_DELETE_PATHS_FAIL, count($failed), self::format_path_list($failed, 10)));
            }
        }

        clearstatcache();
        return !file_exists($path) && !is_link($path);
    }

    private static function theme_delete_preflight_message(array $scan): string
    {
        $shown = $scan['count'] > count($scan['paths']) ? sprintf(_MA_TADADM_PREFLIGHT_SHOWN, count($scan['paths'])) : '';
        return sprintf(
            _MA_TADADM_THEME_DELETE_PREFLIGHT,
            htmlspecialchars($scan['user'], ENT_QUOTES),
            $scan['count'],
            $shown,
            self::format_path_list($scan['paths'], 10)
        );
    }

    private static function scan_theme_delete(string $path, array &$scan): void
    {
        if (!is_writable(dirname($path))) {
            self::add_unwritable(dirname($path), $scan);
        }
        if (is_link($path) || !is_dir($path)) {
            return;
        }
        $entries = @scandir($path);
        if (false === $entries) {
            self::add_unwritable($path, $scan);
            return;
        }
        foreach ($entries as $entry) {
            if ('.' !== $entry && '..' !== $entry) {
                self::scan_theme_delete($path . '/' . $entry, $scan);
            }
        }
    }

    private static function remove_theme_tree(string $path, array &$failed): void
    {
        if (is_link($path) || !is_dir($path)) {
            if (!@unlink($path)) {
                $failed[] = $path;
            }
            return;
        }
        $entries = @scandir($path);
        if (false === $entries) {
            $failed[] = $path;
            return;
        }
        foreach ($entries as $entry) {
            if ('.' !== $entry && '..' !== $entry) {
                self::remove_theme_tree($path . '/' . $entry, $failed);
            }
        }
        if (!@rmdir($path)) {
            $failed[] = $path;
        }
    }

    //取得XOOPS升級或補釘
    public static function get_upgrade_file($file_link, $dirname, $xoops_sn, $ssh)
    {
        self::$coreUpgrade = 'upgrade' === $dirname;
        if ('upgrade' === $dirname) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            ignore_user_abort(true);
            UpgradeProgress::start(\Xmf\Request::getString('upgrade_progress_token'));
            UpgradeProgress::setSteps([
                'prepare' => _MA_TADADM_PROGRESS_PHASE_PREPARE,
                'download' => _MA_TADADM_PROGRESS_PHASE_DOWNLOAD,
                'staging' => _MA_TADADM_PROGRESS_PHASE_STAGING,
                'extract' => _MA_TADADM_PROGRESS_PHASE_EXTRACT,
                'check' => _MA_TADADM_PROGRESS_PHASE_CHECK,
                'apply' => _MA_TADADM_PROGRESS_PHASE_APPLY,
                'verify' => _MA_TADADM_PROGRESS_PHASE_VERIFY,
            ]);
        }
        if (!empty($ssh)) {
            $ssh->setTimeout(0);
            $ssh->setKeepAlive(15);
        }
        $TadAmModuleConfig = self::get_adm_config();
        $orig_link         = $file_link;
        $go_warn           = '';
        $fail_url          = $_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean';
        $resolved_download = self::resolve_package_download((string) $file_link, (string) ($TadAmModuleConfig['source'] ?? ''));
        if (null === $resolved_download) {
            self::upgrade_redirect($fail_url, 10, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars((string) $file_link, ENT_QUOTES, 'UTF-8')));
        }
        list($file_link, $new_file) = $resolved_download;

        if ('upgrade' === $dirname) {
            $uploads = XOOPS_ROOT_PATH . '/uploads';
            $staging = XOOPS_ROOT_PATH . '/uploads/tad_adm';
            $work = $staging . '/upgrade';
            $stagingProblem = '';
            if (!is_dir($uploads) || !is_writable($uploads)) {
                $stagingProblem = $uploads;
            } elseif ((!is_dir($staging) && !@mkdir($staging, 0755, true) && !is_dir($staging)) || !is_writable($staging)) {
                $stagingProblem = $staging;
            } elseif (file_exists($work) && (!is_dir($work) || !is_writable($work))) {
                $stagingProblem = $work;
            }
            if ('' !== $stagingProblem) {
                self::upgrade_redirect($fail_url, 15, sprintf(_MA_TADADM_STAGING_WRITE_FAIL, htmlspecialchars($stagingProblem, ENT_QUOTES), htmlspecialchars(UpgradeManifest::php_user(), ENT_QUOTES)));
            }
        } elseif (!empty($ssh) && (!is_writable(XOOPS_ROOT_PATH . '/uploads') || (is_dir(XOOPS_ROOT_PATH . '/uploads/tad_adm') && !is_writable(XOOPS_ROOT_PATH . '/uploads/tad_adm')))) {
            $ssh->exec('mkdir -p ' . escapeshellarg(XOOPS_ROOT_PATH . '/uploads/tad_adm') . ' && chmod 0755 ' . escapeshellarg(XOOPS_ROOT_PATH . '/uploads/tad_adm') . ' 2>&1');
            clearstatcache();
        }

        UpgradeProgress::update(_MA_TADADM_PROGRESS_PREPARE, 'prepare');
        Utility::mk_dir(XOOPS_ROOT_PATH . '/uploads/tad_adm');
        UpgradeProgress::update(sprintf(_MA_TADADM_PROGRESS_DOWNLOAD, basename(parse_url($file_link, PHP_URL_PATH) ?: $file_link)), 'download');
        $download_progress = 'upgrade' === $dirname ? static function (string $stage, string $path): void {
            UpgradeProgress::update('count' === $stage ? _MA_TADADM_PROGRESS_COUNT : sprintf(_MA_TADADM_PROGRESS_SAVE, basename($path)));
        } : null;
        self::copyemz($file_link, $new_file, 0, $xoops_sn, $download_progress);

        if (!is_file($new_file)) {
            self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($file_link, ENT_QUOTES, 'UTF-8')));
        }

        UpgradeProgress::update(_MA_TADADM_PROGRESS_STAGING, 'staging');
        if (is_dir(XOOPS_ROOT_PATH . "/uploads/tad_adm/$dirname")) {
            Utility::delete_directory(XOOPS_ROOT_PATH . "/uploads/tad_adm/$dirname");
        }
        Utility::mk_dir(XOOPS_ROOT_PATH . "/uploads/tad_adm/$dirname");

        UpgradeProgress::update(sprintf(_MA_TADADM_PROGRESS_EXTRACT, basename($new_file)), 'extract');
        $extracted = self::extract_zip($new_file, XOOPS_ROOT_PATH . "/uploads/tad_adm/{$dirname}/");
        if (!$extracted) {
            self::upgrade_redirect($fail_url, 15, sprintf(_MA_TADADM_EXTRACT_FAIL, htmlspecialchars(XOOPS_ROOT_PATH . "/uploads/tad_adm/{$dirname}", ENT_QUOTES)));
        }

        $work_path = XOOPS_ROOT_PATH . "/uploads/tad_adm/{$dirname}";
        $ssh_output = '';

        UpgradeProgress::update(_MA_TADADM_PROGRESS_CHECK, 'check');
        if (is_file("{$work_path}/upgrade.json")) {
            // 新機制：單一流程檔，自動判斷以 PHP 直接執行或轉為 SSH 腳本
            try {
                $steps = UpgradeManifest::load("{$work_path}/upgrade.json", [
                    'ROOT'     => XOOPS_ROOT_PATH,
                    'VAR'      => XOOPS_VAR_PATH,
                    'LIB'      => XOOPS_PATH,
                    'WORK'     => $work_path,
                    'NEW_FILE' => $new_file,
                    'SN'       => $xoops_sn,
                ]);
            } catch (\RuntimeException $e) {
                self::upgrade_redirect($fail_url, 10, sprintf(_MA_TADADM_MANIFEST_INVALID, htmlspecialchars($e->getMessage(), ENT_QUOTES)));
            }

            if ('upgrade' === $dirname) {
                $stepLabels = [];
                foreach ($steps as $step) {
                    $stepLabels[$step['n']] = self::manifest_progress_message($step);
                }
                UpgradeProgress::setManifestSteps($stepLabels);
            }

            if (!empty($ssh)) {
                if (false === file_put_contents("{$work_path}/upgrade.sh", UpgradeManifest::to_shell($steps, 'upgrade' === $dirname))) {
                    self::upgrade_redirect($fail_url, 5, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, "{$work_path}/upgrade.sh"));
                }
                UpgradeProgress::update(_MA_TADADM_PROGRESS_SSH, 'apply');
                if ('upgrade' === $dirname) {
                    $output = '';
                    $buffer = '';
                    $byNumber = [];
                    foreach ($steps as $step) {
                        $byNumber[$step['n']] = $step;
                    }
                    $callback = static function ($chunk) use (&$output, &$buffer, $byNumber): void {
                        $output .= $chunk;
                        $buffer .= $chunk;
                        while (false !== ($newline = strpos($buffer, "\n"))) {
                            $line = rtrim(substr($buffer, 0, $newline), "\r");
                            $buffer = substr($buffer, $newline + 1);
                            if (preg_match('/^TAD_ADM_PROGRESS (\d+)$/D', $line, $match) && isset($byNumber[(int) $match[1]])) {
                                self::manifest_progress($byNumber[(int) $match[1]]);
                            }
                        }
                    };
                    $ssh_output = self::run_core_ssh_script($ssh, "{$work_path}/upgrade.sh", $fail_url, $callback, $output);
                } else {
                    $output = '';
                    $ssh_output = self::run_core_ssh_script($ssh, "{$work_path}/upgrade.sh", $fail_url, null, $output);
                }
                [$sh_errors, $sh_warnings] = UpgradeManifest::parse_shell_output($ssh_output);
                if ($sh_errors) {
                    self::upgrade_redirect($fail_url, 30, sprintf(_MA_TADADM_SSH_STEPS_FAIL, htmlspecialchars(implode("\n", $sh_errors) . "\n" . $ssh_output, ENT_QUOTES)));
                }
                if ($sh_warnings) {
                    $go_warn = self::manifest_ssh_warnings($sh_warnings, $steps, $ssh_output);
                }
            } else {
                $preflight = UpgradeManifest::preflight($steps, XOOPS_ROOT_PATH);
                if ($preflight['count'] > 0) {
                    self::xoops_ssh_form($orig_link, $xoops_sn, $dirname, self::preflight_message($preflight));
                    return false;
                }
                UpgradeProgress::update(_MA_TADADM_PROGRESS_PHASE_APPLY, 'apply');
                $report = UpgradeManifest::run_php($steps, [self::class, 'manifest_progress']);
                if (!empty($report['errors'])) {
                    self::upgrade_redirect($fail_url, 30, sprintf(_MA_TADADM_COPY_FAIL, count($report['errors']), self::format_path_list($report['errors'], 10)));
                }
                $warns = [];
                foreach ($report['warnings'] as [$n, $op, $count, $sample]) {
                    $warns[] = sprintf(_MA_TADADM_WARN_STEP, $n, $op, $count, htmlspecialchars($sample, ENT_QUOTES));
                }
                $go_warn = implode('; ', $warns);
            }
        } elseif (!empty($ssh)) {
            if (!is_file("{$work_path}/ssh.txt")) {
                self::upgrade_redirect($fail_url, 5, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, "{$work_path}/ssh.txt"));
            }
            $sh     = "#!/bin/sh\n";
            $handle = fopen("{$work_path}/ssh.txt", 'rb');
            if ($handle) {
                while (false !== ($buffer = fgets($handle, 4096))) {
                    $buffer = str_replace('XOOPS_ROOT_PATH', XOOPS_ROOT_PATH, $buffer);
                    $buffer = str_replace('XOOPS_VAR_PATH', XOOPS_VAR_PATH, $buffer);
                    $buffer = str_replace('XOOPS_PATH', XOOPS_PATH, $buffer);
                    $buffer = str_replace('NEW_FILE', $new_file, $buffer);
                    $buffer = str_replace('XOOPS_SN', $xoops_sn, $buffer);
                    $buffer = str_replace("\r", "\n", $buffer);
                    $sh .= $buffer;
                }
                fclose($handle);
            }
            if (false === file_put_contents("{$work_path}/upgrade.sh", $sh)) {
                self::upgrade_redirect($fail_url, 5, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, "{$work_path}/upgrade.sh"));
            }
            @chmod("{$work_path}/upgrade.sh", 0600);
            UpgradeProgress::update(_MA_TADADM_PROGRESS_SSH, 'apply');
            $output = '';
            $ssh_output = self::run_core_ssh_script($ssh, "{$work_path}/upgrade.sh", $fail_url, null, $output);

        } else {
            if (!is_file("{$work_path}/go.txt")) {
                self::upgrade_redirect($fail_url, 5, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, "{$work_path}/go.txt"));
            }
            // [修補 CWE-94] 以白名單式檔案操作取代 eval(go.txt)
            // 先檢查寫入權限：任何目標不可寫就在變更檔案之前中止，避免網站半新半舊
            $preflight = self::preflight_go_scan("{$work_path}/go.txt", $new_file);
            if ($preflight['count'] > 0) {
                self::xoops_ssh_form($orig_link, $xoops_sn, $dirname, self::preflight_message($preflight));
                return false;
            }
            UpgradeProgress::update(_MA_TADADM_PROGRESS_PHASE_APPLY, 'apply');
            $report = self::execute_go_instructions("{$work_path}/go.txt", $new_file, 0, static function (string $operation, string $path): void {
                UpgradeProgress::update('copy' === $operation ? sprintf(_MA_TADADM_PROGRESS_COPY, $path) : sprintf(_MA_TADADM_PROGRESS_STEP, $operation, $path));
            });
            if (!empty($report['copy'])) {
                self::upgrade_redirect($fail_url, 30, sprintf(_MA_TADADM_COPY_FAIL, count($report['copy']), self::format_path_list($report['copy'], 10)));
            }
            $go_warn = self::go_warnings($report);
        }

        if ('upgrade' === $dirname) {
            UpgradeProgress::update(_MA_TADADM_PROGRESS_PHASE_VERIFY, 'verify');
            // 確認 /upgrade 目錄真的已被複製到網站根目錄，避免導向 404
            if (!is_dir(XOOPS_ROOT_PATH . '/upgrade')) {
                $msg = sprintf(_MA_TADADM_UPGRADE_DIR_MISSING, XOOPS_ROOT_PATH . '/upgrade');
                if (!empty($ssh_output)) {
                    $msg .= '<pre>' . htmlspecialchars($ssh_output, ENT_QUOTES) . '</pre>';
                }
                self::upgrade_redirect($fail_url, 10, $msg);
            }
            self::show_core_upgrade_handoff($go_warn);
            return false;
        } else {
            return true;
        }
    }

    private static function show_core_upgrade_handoff(string $warning): void
    {
        global $xoopsTpl;

        $sessionRestored = UpgradeProgress::resumeSession();
        $xoopsTpl->assign('now_op', 'upgrade_handoff');
        $xoopsTpl->assign('upgrade_handoff_url', XOOPS_URL . '/upgrade/');
        $xoopsTpl->assign('upgrade_handoff_message', _MA_TADADM_UPGRADE_FROM_URL);
        $xoopsTpl->assign('upgrade_handoff_warning', '' === $warning ? '' : sprintf(_MA_TADADM_UPGRADE_WARN, $warning));
        $xoopsTpl->assign('upgrade_handoff_session_error', $sessionRestored ? '' : _MA_TADADM_SESSION_RESTORE_FAIL);
        $xoopsTpl->assign('upgrade_handoff_delay', $sessionRestored && '' === $warning ? 3 : 0);
    }

    private static function manifest_ssh_warnings(array $warnings, array $steps, string $output): string
    {
        $byNumber = [];
        foreach ($steps as $step) {
            $byNumber[$step['n']] = $step;
        }
        $items = [];
        foreach (array_unique($warnings) as $warning) {
            if (preg_match('/^TAD_ADM_WARN step (\d+) (\S+)$/D', $warning, $match)
                && isset($byNumber[(int) $match[1]])) {
                $step = $byNumber[(int) $match[1]];
                $paths = $step['paths'] ?? (isset($step['path']) ? [$step['path']] : []);
                $target = $paths ? implode(', ', $paths) : ($step['to'] ?? '');
                $items[] = sprintf(_MA_TADADM_SSH_WARN_STEP, (int) $match[1], htmlspecialchars($step['op'], ENT_QUOTES), htmlspecialchars($target, ENT_QUOTES));
            } else {
                $items[] = htmlspecialchars($warning, ENT_QUOTES);
            }
        }
        $details = [];
        foreach (preg_split('/\R/', $output) as $line) {
            if ('' !== trim($line) && !preg_match('/^TAD_ADM_(?:PROGRESS|WARN|FAIL|EXIT)\b/', $line)) {
                $details[] = $line;
            }
        }
        $result = '<ul><li>' . implode('</li><li>', $items) . '</li></ul>';
        if ($details) {
            $result .= '<div>' . _MA_TADADM_SSH_WARN_OUTPUT . '</div><pre>' . htmlspecialchars(implode("\n", $details), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
        }
        return $result;
    }

    private static function run_core_ssh_script($ssh, string $script, string $failUrl, ?callable $callback, string &$output): string
    {
        $command = 'sh ' . escapeshellarg($script) . " 2>&1; tad_adm_status=\$?; printf '\\nTAD_ADM_EXIT %s\\n' \"\$tad_adm_status\"; exit \"\$tad_adm_status\"";
        try {
            $result = $ssh->exec($command, $callback);
            if (null === $callback && is_string($result)) {
                $output = $result;
            }
            $status = $ssh->getExitStatus();
            $timedOut = $ssh->isTimeout();
        } catch (\RuntimeException $e) {
            $details = htmlspecialchars($e->getMessage(), ENT_QUOTES);
            self::upgrade_redirect($failUrl, 30, _MA_TADADM_SSH_INCOMPLETE . '<pre>' . $details . '</pre>');
        }

        $completed = preg_match('/(?:^|\n)TAD_ADM_EXIT ([0-9]+)\r?\n?$/D', $output, $match);
        if (false === $result || $timedOut || !$completed || 0 !== $status || '0' !== $match[1]) {
            $details = trim($output);
            $details .= "\nSSH exit status: " . (false === $status || null === $status ? 'unavailable' : $status);
            self::upgrade_redirect($failUrl, 30, _MA_TADADM_SSH_INCOMPLETE . '<pre>' . htmlspecialchars(trim($details), ENT_QUOTES) . '</pre>');
        }
        return trim((string) preg_replace('/(?:^|\n)TAD_ADM_EXIT [0-9]+\r?\n?$/D', '', $output));
    }

    private static function upgrade_redirect($url, $time, $message, bool $success = false): void
    {
        global $xoopsConfig;

        $sessionRestored = UpgradeProgress::resumeSession();
        if (!$sessionRestored) {
            $message .= '<br>' . _MA_TADADM_SESSION_RESTORE_FAIL;
        }
        if (!$sessionRestored || (self::$coreUpgrade && !$success)) {
            // The AJAX redirect can lose or misrender error messages; use XOOPS's redirect page.
            $xoopsConfig['redirect_message_ajax'] = 0;
            $time = max(30, $time);
        }
        if (self::$coreUpgrade && !$success) {
            $safeUrl = htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
            $message = '<div id="tad-adm-upgrade-error" data-redirect-url="' . $safeUrl . '">' . $message . '</div>';
        }
        redirect_header($url, $time, $message);
    }

    /**
     * 檢查目前主機的 max_execution_time 是否不足 150 秒且無法由程式自動解除。
     * 不阻擋升級，只在低於 150 秒且無法調整時回傳警告與主機修改指引。
     */
    private static function check_time_limit_warning(): string
    {
        $original = (int) ini_get('max_execution_time');
        if (0 === $original || $original >= 150) {
            return '';
        }
        if (function_exists('set_time_limit') && @set_time_limit(0)) {
            @set_time_limit($original);
            return '';
        }
        return self::time_limit_help_message();
    }

    /**
     * 依目前主機 PHP 環境（SAPI、php.ini 路徑、disable_functions、作業系統）產生解除執行時間限制的修改指引
     */
    private static function time_limit_help_message(): string
    {
        $sapi = PHP_SAPI;
        $phpMinor = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $iniFile = php_ini_loaded_file();
        $iniLabel = (is_string($iniFile) && '' !== $iniFile)
            ? '<code>' . htmlspecialchars($iniFile, ENT_QUOTES, 'UTF-8') . '</code>'
            : htmlspecialchars(self::ssh_status_label('_MA_TADADM_TIME_LIMIT_INI_UNKNOWN', '(php.ini path unavailable)'), ENT_QUOTES, 'UTF-8');
        $maxTime = (string) ini_get('max_execution_time');
        $disabledList = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $isDisabled = !function_exists('set_time_limit') || in_array('set_time_limit', $disabledList, true);

        $envItems = [
            sprintf(
                self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_SAPI', 'SAPI: %1$s (PHP %2$s)'),
                '<code>' . htmlspecialchars($sapi, ENT_QUOTES, 'UTF-8') . '</code>',
                htmlspecialchars($phpMinor, ENT_QUOTES, 'UTF-8')
            ),
            sprintf(
                self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_INI', 'php.ini: %s'),
                $iniLabel
            ),
            sprintf(
                self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_MAX', 'max_execution_time: %s s'),
                htmlspecialchars($maxTime, ENT_QUOTES, 'UTF-8')
            ),
            $isDisabled
                ? self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_DISABLED', 'set_time_limit is disabled in disable_functions')
                : self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_LOCKED', 'set_time_limit is blocked by server configuration'),
        ];

        $steps = [
            sprintf(
                $isDisabled
                    ? self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_DISABLE', 'Edit %s and remove set_time_limit from disable_functions, or set max_execution_time = 0.')
                    : self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_LOCKED', 'Edit %s and set max_execution_time = 0.'),
                $iniLabel
            ),
        ];

        if ('Windows' === PHP_OS_FAMILY) {
            $steps[] = self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_RESTART_WIN', 'Restart Apache/PHP from your server control panel.');
        } elseif (false !== stripos($sapi, 'fpm')) {
            $steps[] = sprintf(
                self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_RESTART_FPM', 'Restart PHP-FPM (e.g. sudo systemctl restart php%s-fpm).'),
                htmlspecialchars($phpMinor, ENT_QUOTES, 'UTF-8')
            );
        } elseif (false !== stripos($sapi, 'apache')) {
            $steps[] = self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_RESTART_APACHE', 'Restart Apache.');
        } else {
            $steps[] = self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_RESTART_GENERIC', 'Restart your web server or PHP service.');
        }

        $steps[] = self::ssh_status_label('_MA_TADADM_TIME_LIMIT_STEP_SHARED', 'On shared hosting, adjust max_execution_time in your control panel or upgrade manually.');

        $warnLead = sprintf(
            self::ssh_status_label('_MA_TADADM_UPGRADE_TIME_LIMIT_WARN', 'Warning: PHP max_execution_time is only %s seconds (below 150s) and cannot be raised automatically.'),
            htmlspecialchars($maxTime, ENT_QUOTES, 'UTF-8')
        );

        return '<p class="mb-2"><strong>' . $warnLead . '</strong></p>'
            . '<div class="mb-1"><strong>' . self::ssh_status_label('_MA_TADADM_TIME_LIMIT_ENV_TITLE', 'Detected PHP environment:') . '</strong></div>'
            . '<ul class="mb-2"><li>' . implode('</li><li>', $envItems) . '</li></ul>'
            . '<div class="mb-1"><strong>' . self::ssh_status_label('_MA_TADADM_TIME_LIMIT_HOWTO_TITLE', 'How to fix:') . '</strong></div>'
            . '<ol class="mb-0"><li>' . implode('</li><li>', $steps) . '</li></ol>';
    }

    private static function redirect_after_progress(string $url, int $time, string $message): void
    {
        UpgradeProgress::resumeSession();
        redirect_header($url, $time, $message);
    }

    private static function ssh_status_label(string $constName, string $fallback): string
    {
        return defined($constName) ? (string) constant($constName) : $fallback;
    }

    public static function manifest_progress(array $step): void
    {
        UpgradeProgress::update(self::manifest_progress_message($step), 'manifest-' . $step['n']);
    }

    private static function manifest_progress_message(array $step): string
    {
        if ('copy' === $step['op']) {
            return sprintf(_MA_TADADM_PROGRESS_COPY, $step['to']);
        }
        return sprintf(_MA_TADADM_PROGRESS_STEP, $step['op'], $step['path'] ?? implode(', ', $step['paths'] ?? []));
    }

    private static function is_https_request(): bool
    {
        if (!empty($_SERVER['HTTPS']) && 'off' !== strtolower((string) $_SERVER['HTTPS'])) {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && 443 === (int) $_SERVER['SERVER_PORT']) {
            return true;
        }
        if (defined('XOOPS_URL') && 0 === stripos((string) XOOPS_URL, 'https://')) {
            return true;
        }
        return false;
    }

    /**
     * 確保 HttpOnly Session Cookie 中有一把隨機 32-byte 金鑰（用於拆分加密暫存 SSH 密碼）
     */
    public static function ensure_ssh_cache_key(): ?string
    {
        if (!extension_loaded('openssl')) {
            return null;
        }
        $cookieVal = isset($_COOKIE[self::SSH_CACHE_COOKIE]) ? (string) $_COOKIE[self::SSH_CACHE_COOKIE] : '';
        if (preg_match('/^[0-9a-f]{64}$/', $cookieVal)) {
            $bin = hex2bin($cookieVal);
            if (false !== $bin && 32 === strlen($bin)) {
                return $bin;
            }
        }
        if (headers_sent()) {
            return null;
        }
        $key = random_bytes(32);
        $hex = bin2hex($key);
        setcookie(self::SSH_CACHE_COOKIE, $hex, [
            'expires'  => 0,
            'path'     => '/',
            'secure'   => self::is_https_request(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        $_COOKIE[self::SSH_CACHE_COOKIE] = $hex;
        return $key;
    }

    /**
     * 以 AES-256-GCM 加密 SSH 密碼：密文與 TTL 存於 Session，金鑰僅存於 HttpOnly Session Cookie
     */
    public static function store_ssh_password(string $password): bool
    {
        unset($_SESSION['tad_adm_ssh_passwd']);
        if ('' === $password || !extension_loaded('openssl')) {
            return false;
        }
        $key = self::ensure_ssh_cache_key();
        if (null === $key) {
            return false;
        }
        $iv         = random_bytes(12);
        $tag        = '';
        $ciphertext = openssl_encrypt($password, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false === $ciphertext || '' === $tag) {
            return false;
        }
        $_SESSION['tad_adm_ssh_passwd_enc'] = [
            'iv'  => base64_encode($iv),
            'tag' => base64_encode($tag),
            'ct'  => base64_encode($ciphertext),
            'exp' => time() + self::SSH_CACHE_TTL,
        ];
        return true;
    }

    /**
     * 讀取並解密暫存於本次工作階段的 SSH 密碼（過期或無效時自動清除）
     */
    public static function get_cached_ssh_password(): ?string
    {
        if (!extension_loaded('openssl')) {
            return null;
        }
        $enc = $_SESSION['tad_adm_ssh_passwd_enc'] ?? null;
        if (!is_array($enc) || empty($enc['iv']) || empty($enc['tag']) || empty($enc['ct']) || empty($enc['exp'])) {
            return null;
        }
        if (time() > (int) $enc['exp']) {
            self::clear_ssh_password_cache();
            return null;
        }
        $cookieVal = isset($_COOKIE[self::SSH_CACHE_COOKIE]) ? (string) $_COOKIE[self::SSH_CACHE_COOKIE] : '';
        if (!preg_match('/^[0-9a-f]{64}$/', $cookieVal)) {
            self::clear_ssh_password_cache();
            return null;
        }
        $key = hex2bin($cookieVal);
        $iv  = base64_decode((string) $enc['iv'], true);
        $tag = base64_decode((string) $enc['tag'], true);
        $ct  = base64_decode((string) $enc['ct'], true);
        if (false === $key || false === $iv || false === $tag || false === $ct) {
            self::clear_ssh_password_cache();
            return null;
        }
        $plain = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false === $plain) {
            self::clear_ssh_password_cache();
            return null;
        }
        $_SESSION['tad_adm_ssh_passwd_enc']['exp'] = time() + self::SSH_CACHE_TTL;
        return $plain;
    }

    /**
     * 立即將 Session 寫入儲存區後再重新開啟。
     * PHP 預設在請求結束時才寫入 Session，長時間執行的請求若被主機中斷，
     * 或期間有其他請求以舊資料覆寫，剛暫存的資料就會遺失。
     */
    private static function persist_session(): void
    {
        if (PHP_SESSION_ACTIVE !== session_status() || headers_sent()) {
            return;
        }
        if (!session_write_close()) {
            error_log('[tad_adm] Unable to write session after SSH login');
            return;
        }
        if (!@session_start()) {
            error_log('[tad_adm] Unable to reopen session after SSH login');
        }
    }

    public static function has_cached_ssh_password(): bool
    {
        return null !== self::get_cached_ssh_password();
    }

    public static function clear_ssh_password_cache(): void
    {
        unset($_SESSION['tad_adm_ssh_passwd'], $_SESSION['tad_adm_ssh_passwd_enc']);
        unset($_COOKIE[self::SSH_CACHE_COOKIE]);
        if (!headers_sent()) {
            setcookie(self::SSH_CACHE_COOKIE, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => self::is_https_request(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
    }

    //登入SSH
    public static function ssh_login($ssh_host, $ssh_id, $ssh_passwd, $file_link = '', $dirname = '', $act = '', $update_sn = '', $xoops_sn = '', $module_sn = '')
    {
        if (1 === \Xmf\Request::getInt('clear_ssh_cache', 0, 'POST')) {
            self::clear_ssh_password_cache();
            $clearedMsg = defined('_MA_TADADM_SSH_PASS_CLEARED') ? _MA_TADADM_SSH_PASS_CLEARED : '';
            if ($xoops_sn) {
                self::xoops_ssh_form($file_link, $xoops_sn, $act, $clearedMsg);
            } elseif (in_array($act, ['install_other', 'upgrade_other'], true)) {
                global $xoopsTpl;
                $xoopsTpl->assign('action', 'main.php');
                $xoopsTpl->assign('now_op', 'login_form');
                $xoopsTpl->assign('dirname', '');
                $xoopsTpl->assign('act', $act);
                $xoopsTpl->assign('update_sn', $update_sn);
                $xoopsTpl->assign('module_sn', $module_sn);
                $xoopsTpl->assign('file_link', $file_link);
                $xoopsTpl->assign('ssh_preflight_message', $clearedMsg);
                $xoopsTpl->assign('tad_adm_ssh_id', $_SESSION['tad_adm_ssh_id'] ?? '');
                $xoopsTpl->assign('tad_adm_ssh_passwd', '');
                $xoopsTpl->assign('has_cached_ssh_passwd', false);
                $xoopsTpl->assign('token_html', isset($GLOBALS['xoopsSecurity']) && is_object($GLOBALS['xoopsSecurity']) ? $GLOBALS['xoopsSecurity']->getTokenHTML() : '');
            } else {
                self::package_ssh_form($file_link, $dirname, $act, $update_sn, $clearedMsg);
            }
            return;
        }

        $effective_passwd = (string) $ssh_passwd;
        if ('' === $effective_passwd) {
            $cached_passwd = self::get_cached_ssh_password();
            if (null !== $cached_passwd) {
                $effective_passwd = $cached_passwd;
            }
        }

        $TadAmModuleConfig = self::get_adm_config();

        // 建立 SSH 連線
        $ssh = Utility::ssh_login($ssh_host, $TadAmModuleConfig['ssh_port'], $ssh_id, $effective_passwd);

        if (!empty($ssh_host)) {
            $_SESSION['tad_adm_ssh_host'] = $ssh_host;
        }

        if (!empty($ssh_id)) {
            $_SESSION['tad_adm_ssh_id'] = $ssh_id;
        }

        // 不明文存入 Session；改以 HttpOnly Cookie 金鑰 + Session 密文短期加密暫存
        self::store_ssh_password($effective_passwd);
        // 安裝升級可能執行很久，甚至被主機中斷；先把暫存密碼寫回 Session，避免請求結束前遺失
        self::persist_session();

        // 釋放 Session 鎖定並啟用進度檔，讓前端按鈕可即時顯示下載中／解壓中／覆蓋中等狀態
        // （XOOPS 核心升級已在 get_upgrade_file() 自行初始化步驟式進度）
        $progress_token = \Xmf\Request::getString('upgrade_progress_token', '', 'POST');
        if ('' !== $progress_token && !($xoops_sn && 'upgrade' === $act)) {
            UpgradeProgress::start($progress_token);
        }

        $work_dir = self::get_work_dir($act);

        //登入後要做的事
        if ($xoops_sn) {
            // die("next_to_up($file_link, $dirname, $work_dir, $update_sn, $act, $ssh);");
            self::next_to_up($file_link, $xoops_sn, $act, $ssh);
        } elseif (in_array($act, ['install_other', 'upgrade_other'], true)) {
            self::do_other($file_link, $update_sn, $module_sn, $act, $ssh);
            header('location: main.php');
            exit;
        } else {
            self::next_to_do($file_link, $dirname, $work_dir, $update_sn, $act, $ssh);
        }
    }

    public static function get_work_dir($act)
    {
        $work_dir = '';
        if (false !== mb_strpos($act, 'theme')) {
            $work_dir = 'themes';
        } elseif (false !== mb_strpos($act, 'adm_tpl')) {
            $work_dir = 'modules/system/themes';
        } elseif (false !== mb_strpos($act, 'module')) {
            $work_dir = 'modules';
        }

        return $work_dir;
    }

    public static function copyemz($file1, $file2, $update_sn = '', $xoops_sn = '', ?callable $progress = null)
    {
        global $xoopsConfig;

        $TadAmModuleConfig = self::get_adm_config();
        $ver               = (int) str_replace('.', '', substr(XOOPS_VERSION, 6, 5));
        if ($xoops_sn) {
            $add_count_url = $TadAmModuleConfig['source'] . "/modules/tad_modules/api.php?xoops_sn={$xoops_sn}&from=" . XOOPS_URL . "&sitename={$xoopsConfig['sitename']}&theme={$xoopsConfig['theme_set']}&version=$ver&language={$xoopsConfig['language']}";
        } else {
            $add_count_url = $TadAmModuleConfig['source'] . "/modules/tad_modules/api.php?update_sn={$update_sn}&from=" . XOOPS_URL . "&sitename={$xoopsConfig['sitename']}&theme={$xoopsConfig['theme_set']}&version=$ver&language={$xoopsConfig['language']}";
        }

        $url = $file1;

        // 限定網站安裝的套件：以授權金鑰簽章下載，並比對檔案雜湊
        $private_sn = self::private_download_sn((string) $url, (string) ($TadAmModuleConfig['source'] ?? ''));
        if ($private_sn > 0) {
            $result = self::private_request('download', $private_sn);
            if (null === $result || '' === $result['body']) {
                self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 5, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')) . ' (' . _MA_TADADM_PRIVATE_DENIED . ')');
            }
            if (64 === strlen($result['sha256']) && !hash_equals($result['sha256'], hash('sha256', $result['body']))) {
                self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 5, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')) . ' (sha256)');
            }
            $contentx = $result['body'];

            // 回報計數（非關鍵，失敗不中斷流程）
            if ($progress) {
                $progress('count', $file2);
            }
            $ch = curl_init();
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $add_count_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_exec($ch);
            unset($ch);
        } elseif (function_exists('curl_init')) {
            // ── 下載主檔 ──────────────────────────────────────────
            $ch      = curl_init();
            $timeout = 30; // 原為 5，對大檔案過短

            // [修補] 移除 SSL_VERIFYPEER/HOST 停用，改為強制驗證
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            $contentx = curl_exec($ch);
            if ($contentx === false) {
                $err = curl_error($ch);
                unset($ch);
                self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')) . ' (' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8') . ')');
            }
            unset($ch);

            // ── 回報計數（非關鍵，失敗不中斷流程）────────────────
            if ($progress) {
                $progress('count', $file2);
            }
            $ch      = curl_init();
            $timeout = 5;
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $add_count_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            curl_exec($ch); // 結果不使用
            unset($ch);

        } elseif (function_exists('file_get_contents')) {
            $contentx = file_get_contents($url);
        } else {
            $handle   = fopen($url, 'rb');
            $contentx = stream_get_contents($handle);
            fclose($handle);
        }

        if ($contentx === false || $contentx === '') {
            self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')));
        }

        if ($progress) {
            $progress('save', $file2);
        }
        $openedfile = @fopen($file2, 'wb');
        if (false === $openedfile) {
            self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 15, sprintf(_MA_TADADM_WRITE_FAIL, htmlspecialchars($file2, ENT_QUOTES), htmlspecialchars(UpgradeManifest::php_user(), ENT_QUOTES)));
        }
        $written = fwrite($openedfile, $contentx);
        fclose($openedfile);
        if (false === $written || $written !== strlen($contentx)) {
            self::upgrade_redirect($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 15, sprintf(_MA_TADADM_WRITE_FAIL, htmlspecialchars($file2, ENT_QUOTES), htmlspecialchars(UpgradeManifest::php_user(), ENT_QUOTES)));
        }

        return true;
    }

    public static function getpwuid($file = "")
    {
        return self::GetUsernameFromUid(fileowner($file));
    }

    public static function GetUsernameFromUid($uid)
    {

        if (function_exists('posix_getpwuid')) {
            $a = posix_getpwuid($uid);
            if (is_array($a) && isset($a['name'])) {
                return $a['name'];
            }
        }

        // Avoid shell commands here: exec() is commonly disabled by shared hosts.
        // /etc/passwd has the same colon-delimited format on BSD and GNU systems.
        if (is_readable('/etc/passwd')) {
            $handle = fopen('/etc/passwd', 'rb');
            if ($handle) {
                while (false !== ($line = fgets($handle))) {
                    $entry = explode(':', $line);
                    if (isset($entry[2]) && (string) (int) $entry[2] === (string) (int) $uid) {
                        fclose($handle);
                        return $entry[0];
                    }
                }
                fclose($handle);
            }
        }

        return $uid;
    }

    public static function getgrgid($file = "")
    {
        if (function_exists('posix_getgrgid')) {
            return posix_getgrgid(filegroup($file));
        } else {
            return [];
        }
    }
    private static $chmod_fail = 0;

    public static function chmod_R($path, $filemode, $dirmode)
    {
        if (is_dir($path)) {
            $fileowner = self::getpwuid($path);
            $filegroup = self::getgrgid($path);
            $fileperms = mb_substr(sprintf('%o', fileperms($path)), -4);
            if (!chmod($path, $dirmode)) {
                $dirmode_str = decoct($dirmode);

                // print sprintf(_MA_TADADM_CHMOD_FAILED, $path, $dirmode_str, $fileowner['name'], $filegroup['name'], $fileperms);
                self::$chmod_fail++;

                return;
            }
            $dh = @opendir($path);
            if (false === $dh) {
                self::$chmod_fail++;
                return;
            }
            while (false !== ($file = readdir($dh))) {
                if ('.' !== $file && '..' !== $file) {
                    // skip self and parent pointing directories
                    $fullpath = $path . '/' . $file;
                    self::chmod_R($fullpath, $filemode, $dirmode);
                }
            }
            closedir($dh);
        } else {
            if (is_link($path)) {
                // print "link '$path' is skipped\n";
                return;
            }
            if (!chmod($path, $filemode)) {
                $fileowner    = self::getpwuid($path);
                $filegroup    = self::getgrgid($path);
                $fileperms    = mb_substr(sprintf('%o', fileperms($path)), -4);
                $filemode_str = decoct($filemode);
                // print sprintf(_MA_TADADM_CHMOD_FAILED, $path, $filemode_str, $fileowner['name'], $filegroup['name'], $fileperms);
                self::$chmod_fail++;

                return;
            }
        }
    }

    //下載檔案
    public static function get_new_file($file_link, $dirname, $work_dir, $update_sn, $ssh, $act = '')
    {
        global $inSchoolWeb;

        $TadAmModuleConfig = self::get_adm_config();

        if (!$inSchoolWeb) {
            $fail_url = $_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean';
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $dirname)) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars($dirname, ENT_QUOTES)));
            }
            $orig_link         = $file_link;
            $resolved_download = self::resolve_package_download((string) $file_link, (string) ($TadAmModuleConfig['source'] ?? ''), (string) $dirname);
            if (null === $resolved_download) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars((string) $file_link, ENT_QUOTES, 'UTF-8')));
            }
            list($file_link, $new_file) = $resolved_download;
            self::prepare_package_directory(XOOPS_ROOT_PATH . '/uploads/tad_adm', $fail_url);
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_DOWNLOADING', 'Downloading...'));
            self::copyemz($file_link, $new_file, $update_sn);

            if (!is_file($new_file)) {
                self::redirect_after_progress($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($file_link, ENT_QUOTES, 'UTF-8')));
            }

            $source = XOOPS_ROOT_PATH . "/uploads/tad_adm/$dirname";
            $dest = XOOPS_ROOT_PATH . "/{$work_dir}/{$dirname}";
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_EXTRACTING', 'Extracting...'));
            if (is_dir($source) && !Utility::delete_directory($source)) {
                error_log("[tad_adm] failed to remove previous staging directory: {$source}");
                self::redirect_after_progress($fail_url, 15, sprintf(_MA_TADADM_EXTRACT_FAIL, htmlspecialchars($source, ENT_QUOTES)));
            }

            $extracted = self::extract_zip($new_file, XOOPS_ROOT_PATH . '/uploads/tad_adm/');
            if (!$extracted || !is_dir($source)) {
                if ($extracted && !is_dir($source)) {
                    error_log("[tad_adm] zip extracted but expected directory missing: {$source}");
                }
                self::redirect_after_progress($fail_url, 15, sprintf(_MA_TADADM_EXTRACT_FAIL, htmlspecialchars($source, ENT_QUOTES)));
            }

            if (!empty($ssh)) {
                UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_OVERWRITING', 'Overwriting...'));
                $cmd = '{ mkdir -p ' . escapeshellarg($dest) . ' && cp -R ' . escapeshellarg($source . '/.') . ' ' . escapeshellarg($dest . '/') . '; } 2>&1';
                self::run_ssh_command($ssh, $cmd, $fail_url);
            } else {
                $step = ['n' => 1, 'op' => 'copy', 'optional' => false, 'kind' => 'dir', 'from' => $source, 'to' => $dest];
                $preflight = UpgradeManifest::preflight([$step], XOOPS_ROOT_PATH);
                if ($preflight['count'] > 0) {
                    self::package_ssh_form($orig_link, $dirname, $act, $update_sn, self::preflight_message($preflight));
                    return false;
                }
                UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_OVERWRITING', 'Overwriting...'));
                $report = UpgradeManifest::run_php([$step]);
                if ($report['errors']) {
                    self::redirect_after_progress($fail_url, 30, sprintf(_MA_TADADM_COPY_FAIL, count($report['errors']), self::format_path_list($report['errors'], 10)));
                }
            }
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_FINISHING', 'Finishing...'));
            if (!unlink($new_file)) {
                error_log("[tad_adm] Could not remove downloaded package: $new_file");
            }
        }

        UpgradeProgress::resumeSession();
        if (is_dir(XOOPS_ROOT_PATH . "/{$work_dir}/{$dirname}")) {
            return true;
        }
        self::redirect_after_progress($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_MV_FAIL, XOOPS_ROOT_PATH . "/uploads/tad_adm/$dirname"));
    }

    private static function run_ssh_command($ssh, string $command, string $fail_url, ?string $visibleErrorFormat = null): string
    {
        $timeout = self::prepare_ssh_timeout($ssh);
        $status  = false;
        $reason  = '';
        try {
            $output = $ssh->exec($command);
            $status = $ssh->getExitStatus();
        } catch (\RuntimeException $e) {
            $output = false;
            $reason = sprintf(_MA_TADADM_SSH_REASON_DISCONNECT, $e->getMessage());
        }
        if (false === $output || 0 !== $status) {
            global $xoopsConfig;
            if (null !== $visibleErrorFormat) {
                $xoopsConfig['redirect_message_ajax'] = 0;
            }
            if ('' === $reason) {
                $reason = self::ssh_failure_reason($ssh, $status, $timeout);
            }
            $details    = $reason;
            $outputText = trim((string) $output);
            if ('' !== $outputText) {
                $details .= "\n\n" . _MA_TADADM_SSH_REASON_OUTPUT . "\n" . $outputText;
            }
            self::redirect_after_progress($fail_url, 30, sprintf($visibleErrorFormat ?? _MA_TADADM_SSH_STEPS_FAIL, htmlspecialchars($details, ENT_QUOTES)));
        }
        return (string) $output;
    }

    /**
     * 執行較久的 SSH 指令前調整逾時（phpseclib 預設只等 10 秒，大型套件複製常會超過）。
     * 能解除 PHP 執行時間限制時就不限制 SSH 等待時間；
     * 否則以剩餘的 PHP 執行時間為上限，讓頁面能在被 PHP 中斷前顯示失敗原因。
     */
    private static function prepare_ssh_timeout($ssh): int
    {
        $timeout = 0;
        if (!function_exists('set_time_limit') || !@set_time_limit(0)) {
            $limit = (int) ini_get('max_execution_time');
            if ($limit > 0) {
                $elapsed = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (int) ceil(microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) : 0;
                $timeout = max(10, $limit - $elapsed - 5);
            }
        }
        if (method_exists($ssh, 'setTimeout')) {
            $ssh->setTimeout($timeout);
        }
        if (method_exists($ssh, 'setKeepAlive')) {
            $ssh->setKeepAlive(15);
        }
        return $timeout;
    }

    /**
     * 將 SSH 指令失敗的狀況轉成使用者看得懂的原因說明
     */
    private static function ssh_failure_reason($ssh, $status, int $timeout): string
    {
        if (method_exists($ssh, 'isTimeout') && $ssh->isTimeout()) {
            return sprintf(_MA_TADADM_SSH_REASON_TIMEOUT, $timeout);
        }
        if (false === $status || null === $status) {
            return _MA_TADADM_SSH_REASON_NO_STATUS;
        }
        $hints = [
            126 => _MA_TADADM_SSH_HINT_NO_PERMISSION,
            127 => _MA_TADADM_SSH_HINT_NOT_FOUND,
            137 => _MA_TADADM_SSH_HINT_KILLED,
            143 => _MA_TADADM_SSH_HINT_TERMINATED,
        ];
        return sprintf(_MA_TADADM_SSH_REASON_EXIT, (int) $status) . ($hints[(int) $status] ?? _MA_TADADM_SSH_HINT_SEE_OUTPUT);
    }

    private static function prepare_package_directory(string $path, string $fail_url): void
    {
        if ((!is_dir($path) && !@mkdir($path, 0755, true) && !is_dir($path)) || !is_writable($path) || !is_writable(XOOPS_ROOT_PATH . '/uploads')) {
            self::redirect_after_progress($fail_url, 15, sprintf(_MA_TADADM_STAGING_WRITE_FAIL, htmlspecialchars($path, ENT_QUOTES), htmlspecialchars(UpgradeManifest::php_user(), ENT_QUOTES)));
        }
    }

    /**
     * 解壓套件 ZIP：優先使用 PHP 原生 ZipArchive（支援 UTF-8 檔名、ZIP64、Data Descriptor），
     * 主機未安裝 zip 擴充時才退回 DunZip2。內建防止 Zip Slip 路徑穿越與拒絕符號連結。
     */
    private static function extract_zip(string $zipFile, string $targetDir): bool
    {
        $targetDir = rtrim(str_replace('\\', '/', $targetDir), '/');
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            error_log("[tad_adm] zip extract failed: cannot create target dir {$targetDir}");
            return false;
        }

        if (class_exists(\ZipArchive::class)) {
            $zip  = new \ZipArchive();
            $code = $zip->open($zipFile);
            if (true !== $code) {
                error_log("[tad_adm] ZipArchive::open failed ({$code}) for {$zipFile}");
                return false;
            }

            $ok = true;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rawName = $zip->getNameIndex($i);
                if (false === $rawName || '' === $rawName || false !== strpos($rawName, "\0")) {
                    continue;
                }
                $entry = str_replace('\\', '/', $rawName);
                $isDir = '/' === substr($entry, -1);
                $entry = ltrim(rtrim($entry, '/'), '/');
                if ('' === $entry) {
                    continue;
                }

                // 防止路徑穿越（Zip Slip）
                $parts = explode('/', $entry);
                $safe  = true;
                foreach ($parts as $part) {
                    if ('' === $part || '.' === $part || '..' === $part) {
                        $safe = false;
                        break;
                    }
                }
                if (!$safe) {
                    error_log("[tad_adm] SECURITY: blocked unsafe zip entry: {$rawName}");
                    $ok = false;
                    break;
                }

                // 略過 Unix 符號連結，避免透過 symlink 寫出目標目錄外
                if (method_exists($zip, 'getExternalAttributesIndex')) {
                    $opsys = 0;
                    $attr  = 0;
                    if ($zip->getExternalAttributesIndex($i, $opsys, $attr)
                        && \ZipArchive::OPSYS_UNIX === $opsys
                        && 0120000 === (($attr >> 16) & 0170000)) {
                        error_log("[tad_adm] SECURITY: skipped symlink zip entry: {$rawName}");
                        continue;
                    }
                }

                $dest = $targetDir . '/' . $entry;
                if ($isDir) {
                    if (!is_dir($dest) && !@mkdir($dest, 0755, true) && !is_dir($dest)) {
                        error_log("[tad_adm] ZipArchive failed to create dir: {$dest}");
                        $ok = false;
                        break;
                    }
                    continue;
                }

                $parent = dirname($dest);
                if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                    error_log("[tad_adm] ZipArchive failed to create parent dir: {$parent}");
                    $ok = false;
                    break;
                }

                $in = $zip->getStream($rawName);
                if (false === $in) {
                    error_log("[tad_adm] ZipArchive::getStream failed for entry: {$rawName}");
                    $ok = false;
                    break;
                }
                $out = @fopen($dest, 'wb');
                if (false === $out) {
                    fclose($in);
                    error_log("[tad_adm] ZipArchive failed to open output file: {$dest}");
                    $ok = false;
                    break;
                }
                $copied = stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                if (false === $copied) {
                    error_log("[tad_adm] ZipArchive stream_copy_to_stream failed for: {$dest}");
                    $ok = false;
                    break;
                }
            }

            $zip->close();
            return $ok;
        }

        // 主機未啟用 ZipArchive 時退回 DunZip2
        $zip       = new DunZip2($zipFile);
        $extracted = $zip->unzipAll($targetDir . '/', '', true, 0);
        if (!$extracted) {
            error_log('[tad_adm] DunZip2::unzipAll failed for ' . $zipFile . ': ' . (string) $zip->getLastError());
        }
        $zip->close();
        return (bool) $extracted;
    }

    public static function do_block($act, $update_sn)
    {
        global $xoopsDB, $xoopsConfig;

        $TadAmModuleConfig = self::get_adm_config();
        $source            = empty($TadAmModuleConfig['source']) ? 'https://campus-xoops.tn.edu.tw' : $TadAmModuleConfig['source'];
        $update_sn         = (int) $update_sn;
        $ver               = (int) str_replace('.', '', substr(XOOPS_VERSION, 6, 5));
        $add_count_url     = $source . '/modules/tad_modules/api.php?' . http_build_query([
            'update_sn' => $update_sn,
            'from'      => XOOPS_URL,
            'sitename'  => $xoopsConfig['sitename'] ?? '',
            'theme'     => $xoopsConfig['theme_set'] ?? '',
            'version'   => $ver,
            'language'  => $xoopsConfig['language'] ?? '',
        ]);

        $url = $source . "/uploads/tad_modules/{$update_sn}.json";

        if (function_exists('curl_init')) {
            // [修補 CWE-297] 啟用 SSL 憑證驗證
            $ch      = curl_init();
            $timeout = 5;
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            $data = curl_exec($ch);
            unset($ch);

            $ch      = curl_init();
            $timeout = 5;
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $add_count_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            $count = curl_exec($ch);
            unset($ch);
        } elseif (function_exists('file_get_contents')) {
            $data  = file_get_contents($url);
            $count = file_get_contents($add_count_url);
        } else {
            $handle = fopen($url, 'rb');
            $data   = $handle ? stream_get_contents($handle) : '';
            if ($handle) {
                fclose($handle);
            }

            $handle = fopen($add_count_url, 'rb');
            $count  = $handle ? stream_get_contents($handle) : '';
            if ($handle) {
                fclose($handle);
            }
        }

        $block         = is_string($data) ? json_decode($data, true) : null;
        if (!is_array($block)) {
            // 限定網站安裝的自訂區塊不提供公開 json，改以授權金鑰取得
            $result = self::private_request('block', $update_sn);
            $block  = null === $result ? null : json_decode($result['body'], true);
        }
        if (!is_array($block)) {
            redirect_header($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')));
        }
        $last_modified    = time();
        $block['content'] = \stripslashes((string) ($block['content'] ?? ''));
        $block['title']   = (string) ($block['title'] ?? '');
        $block['side']    = (int) ($block['side'] ?? 0);
        $block['c_type']  = (string) ($block['c_type'] ?? 'H');
        $block['dirname'] = (string) ($block['dirname'] ?? '');

        if ('install' === $act) {
            $sql              = 'INSERT INTO `' . $xoopsDB->prefix('newblocks') . '`
            (`mid`, `func_num`, `options`, `name`, `title`, `content`, `side`, `weight`, `visible`, `block_type`, `c_type`, `isactive`, `dirname`, `func_file`, `show_func`, `edit_func`, `template`, `bcachetime`, `last_modified`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            Utility::query(
                $sql,
                'iissssiiississsssii',
                [0, 0, '', '自訂區塊', $block['title'], $block['content'], $block['side'], 0, 1, 'C', $block['c_type'], 1, $block['dirname'], '', '', '', '', 0, $last_modified]
            )
            or Utility::web_error($sql, __FILE__, __LINE__);

            $block_id  = $xoopsDB->getInsertId();
            $module_id = ($block['side'] <= 1) ? 0 : -1;

            $sql = 'INSERT INTO `' . $xoopsDB->prefix('group_permission') . '`
            (`gperm_groupid`, `gperm_itemid`, `gperm_modid`, `gperm_name`)
            VALUES (?, ?, ?, ?), (?, ?, ?, ?), (?, ?, ?, ?)';
            Utility::query($sql, 'iiisiiisiiis', [1, $block_id, 1, 'block_read', 2, $block_id, 1, 'block_read', 3, $block_id, 1, 'block_read']) or Utility::web_error($sql, __FILE__, __LINE__);

            $sql = 'INSERT INTO `' . $xoopsDB->prefix('block_module_link') . '`
            (`block_id`, `module_id`)
            VALUES (?, ?)';
            Utility::query($sql, 'ii', [$block_id, $module_id]) or Utility::web_error($sql, __FILE__, __LINE__);
        } else {
            $sql              = 'UPDATE `' . $xoopsDB->prefix('newblocks') . '`
            SET `content` = ?, `last_modified` = ?
            WHERE `dirname` = ?';
            Utility::query($sql, 'sis', [$block['content'], $last_modified, $block['dirname']]) or Utility::web_error($sql, __FILE__, __LINE__);
        }
    }

    /**
     * 向伺服器取得套件的 SHA-256 雜湊並與本機下載檔案比對。
     * 伺服器端需在同路徑提供 <filename>.sha256 檔案。
     *
     * [修補 CWE-494] 防止以竄改套件進行供應鏈攻擊。
     */
    private static function verify_package_hash(string $file_link, string $local_file, string $source): bool
    {
        $hash_url = $file_link . '.sha256';

        $remote_hash = '';
        if (function_exists('curl_init')) {
            $ch = curl_init();
            self::apply_curl_ssl_options($ch);
            curl_setopt($ch, CURLOPT_URL, $hash_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            $remote_hash = curl_exec($ch);
            unset($ch);
        } elseif (function_exists('file_get_contents')) {
            $remote_hash = file_get_contents($hash_url);
        }

        // 取第一個 token（相容 "hash  filename" 格式）
        $remote_hash = strtolower(trim(explode(' ', trim((string) $remote_hash))[0]));

        if (empty($remote_hash) || strlen($remote_hash) !== 64) {
            // 伺服器尚未提供雜湊檔：記錄警告但暫時放行，
            // 待伺服器端部署完成後改為 return false。
            error_log("[tad_adm] WARNING: no remote hash available for {$file_link}");
            return true;
        }

        $local_hash = hash_file('sha256', $local_file);

        return hash_equals($remote_hash, $local_hash);
    }

    /**
     * 解析 go.txt 並以白名單操作取代 eval()。
     *
     * [修補 CWE-94] go.txt 僅允許三種指令：
     *   full_copy(<src>, <dst>)
     *   chmod_R(<path>, <filemode>, <dirmode>)
     *   delete_directory(<path>)
     *
     * 所有路徑均限制在 XOOPS_ROOT_PATH 之內，防止路徑穿越。
     */
    private static function execute_go_instructions(string $go_file, string $new_file, int $module_sn = 0, ?callable $progress = null): array
    {
        $report = ['copy' => [], 'blocked' => 0, 'chmod' => 0, 'delete' => 0];
        if (!is_file($go_file)) {
            $report['copy'][] = $go_file;
            return $report;
        }

        $handle = fopen($go_file, 'rb');
        if (!$handle) {
            $report['copy'][] = $go_file;
            return $report;
        }
        self::$chmod_fail = 0;

        while (false !== ($raw = fgets($handle, 4096))) {
            $line = str_replace('XOOPS_ROOT_PATH', XOOPS_ROOT_PATH, $raw);
            $line = str_replace('XOOPS_VAR_PATH', XOOPS_VAR_PATH, $line);
            $line = str_replace('XOOPS_PATH', XOOPS_PATH, $line);
            $line = str_replace('NEW_FILE', $new_file, $line);
            $line = str_replace('MODULE_SN', (string) $module_sn, $line);
            $line = trim($line);

            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }

            // ── full_copy(<src>, <dst>) ─────────────────────────
            if (preg_match('/^full_copy\s*\(\s*(["\']?)(.+?)\1\s*,\s*(["\']?)(.+?)\3\s*\)\s*;?$/i', $line, $m)) {
                $src = self::sanitize_path($m[2]);
                $dst = self::sanitize_path($m[4]);
                if ($src && $dst) {
                    if ($progress) {
                        $progress('copy', $dst);
                    }
                    self::copy_tree($src, $dst, $report['copy']);
                    if ($report['copy']) {
                        break;
                    }
                } else {
                    $report['blocked']++;
                }
                continue;
            }

            // ── chmod_R(<path>, <filemode>, <dirmode>) ──────────
            if (preg_match('/^chmod_R\s*\(\s*(["\']?)(.+?)\1\s*,\s*(0[0-7]{3,4})\s*,\s*(0[0-7]{3,4})\s*\)\s*;?$/i', $line, $m)) {
                $path     = self::sanitize_path($m[2]);
                $filemode = octdec($m[3]);
                $dirmode  = octdec($m[4]);
                if ($path) {
                    if ($progress) {
                        $progress('chmod', $path);
                    }
                    self::chmod_R($path, $filemode, $dirmode);
                } else {
                    $report['blocked']++;
                }
                continue;
            }

            // ── delete_directory(<path>) ────────────────────────
            if (preg_match('/^delete_directory\s*\(\s*(["\']?)(.+?)\1\s*\)\s*;?$/i', $line, $m)) {
                $path = self::sanitize_path($m[2]);
                if ($path) {
                    if ($progress) {
                        $progress('delete', $path);
                    }
                    Utility::delete_directory($path);
                    if (file_exists($path)) {
                        $report['delete']++;
                    }
                } else {
                    $report['blocked']++;
                }
                continue;
            }

            // 不符合白名單 → 記錄並跳過，絕不執行
            error_log("[tad_adm] SECURITY: unknown go.txt instruction blocked: " . $line);
            $report['blocked']++;
        }

        fclose($handle);
        $report['chmod'] = self::$chmod_fail;

        return $report;
    }

    /** 複製目錄樹並收集失敗的目標路徑 */
    private static function copy_tree(string $src, string $dst, array &$failed): void
    {
        if (is_dir($src)) {
            if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
                $failed[] = $dst;
                return;
            }
            $entries = @scandir($src);
            if (false === $entries) {
                $failed[] = $src;
                return;
            }
            foreach ($entries as $item) {
                if ('.' !== $item && '..' !== $item) {
                    self::copy_tree($src . '/' . $item, $dst . '/' . $item, $failed);
                }
            }
        } elseif (is_file($src)) {
            if (!@copy($src, $dst)) {
                $failed[] = $dst;
            }
        } else {
            $failed[] = $src;
        }
    }

    /** 只讀掃描 go.txt 的 full_copy 目標，找出 PHP 無法寫入的路徑 */
    private static function preflight_go_scan(string $go_file, string $new_file, int $module_sn = 0): array
    {
        $result         = ['count' => 0, 'paths' => [], 'seen' => [], 'root' => XOOPS_ROOT_PATH];
        $result['user'] = function_exists('posix_geteuid') && function_exists('posix_getpwuid')
            ? (posix_getpwuid(posix_geteuid())['name'] ?? get_current_user())
            : get_current_user();
        if (!is_file($go_file)) {
            return $result;
        }
        foreach (file($go_file, FILE_IGNORE_NEW_LINES) as $raw) {
            $line = str_replace(['XOOPS_ROOT_PATH', 'XOOPS_VAR_PATH', 'XOOPS_PATH', 'NEW_FILE', 'MODULE_SN'], [XOOPS_ROOT_PATH, XOOPS_VAR_PATH, XOOPS_PATH, $new_file, (string) $module_sn], $raw);
            if (!preg_match('/^\s*full_copy\s*\(\s*(["\']?)(.+?)\1\s*,\s*(["\']?)(.+?)\3\s*\)\s*;?\s*$/i', $line, $m)) {
                continue;
            }
            $src = self::sanitize_path($m[2]);
            $dst = self::sanitize_path($m[4]);
            if ($src && $dst) {
                self::scan_unwritable($src, $dst, $result);
            }
        }

        return $result;
    }

    private static function scan_unwritable(string $src, string $dst, array &$result): void
    {
        if (is_dir($src)) {
            if (!file_exists($dst)) {
                $parent = dirname($dst);
                while (!file_exists($parent) && dirname($parent) !== $parent) {
                    $parent = dirname($parent);
                }
                if (!is_writable($parent)) {
                    self::add_unwritable($parent, $result);
                }
                return;
            }
            if (!is_dir($dst) || !is_writable($dst)) {
                self::add_unwritable($dst, $result);
                return;
            }
            $entries = @scandir($src);
            if (false === $entries) {
                self::add_unwritable($src, $result);
                return;
            }
            foreach ($entries as $item) {
                if ('.' !== $item && '..' !== $item) {
                    self::scan_unwritable($src . '/' . $item, $dst . '/' . $item, $result);
                }
            }
        } elseif (is_file($src) && file_exists($dst) && (is_dir($dst) || !is_writable($dst))) {
            self::add_unwritable($dst, $result);
        }
    }

    private static function add_unwritable(string $path, array &$result): void
    {
        if (!isset($result['seen'][$path])) {
            $result['seen'][$path] = true;
            $result['count']++;
            if (count($result['paths']) < 10) {
                $result['paths'][] = $path;
            }
        }
    }

    private static function format_path_list(array $paths, int $limit): string
    {
        $paths = array_slice(array_unique($paths), 0, $limit);

        return '<code>' . implode('</code><br><code>', array_map(static fn($p) => htmlspecialchars($p, ENT_QUOTES), $paths)) . '</code>';
    }

    private static function preflight_message(array $scan): string
    {
        $shown = $scan['count'] > count($scan['paths']) ? sprintf(_MA_TADADM_PREFLIGHT_SHOWN, count($scan['paths'])) : '';

        return sprintf(_MA_TADADM_PREFLIGHT_FAIL, htmlspecialchars($scan['user'], ENT_QUOTES), $scan['count'], $shown, self::format_path_list($scan['paths'], 10));
    }

    private static function go_warnings(array $report): string
    {
        $w = [];
        if ($report['blocked']) {
            $w[] = sprintf(_MA_TADADM_WARN_BLOCKED, $report['blocked']);
        }
        if ($report['chmod']) {
            $w[] = sprintf(_MA_TADADM_WARN_CHMOD, $report['chmod']);
        }
        if ($report['delete']) {
            $w[] = sprintf(_MA_TADADM_WARN_DELETE, $report['delete']);
        }

        return implode('; ', $w);
    }

    /**
     * 套用安全的 cURL SSL 憑證驗證設定，於支援環境自動啟用作業系統原生憑證庫（CURLSSLOPT_NATIVE_CA）。
     */
    private static function apply_curl_ssl_options($ch): void
    {
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
    }

    /**
     * 驗證並解析套件下載網址與本機儲存路徑（防止 SSRF 與任意路徑寫入）。
     * 僅允許來源網址下的 /uploads/tad_modules/file/<safe>.zip，
     * 或限定網站安裝套件的 /modules/tad_modules/private.php?op=download&update_sn=<數字>，並強制寫入 XOOPS_ROOT_PATH/uploads/。
     */
    private static function resolve_package_download(string $file_link, string $source, string $dirname = ''): ?array
    {
        $source = rtrim('' !== $source ? $source : 'https://campus-xoops.tn.edu.tw', '/');
        $url    = str_replace('[source]', $source, trim($file_link));
        if ('' === $url || false !== strpos($url, "\0")) {
            return null;
        }

        // 限定網站安裝的套件：只接受來源站 private.php 的下載網址，本機檔名由程式決定
        $private_sn = self::private_download_sn($url, $source);
        if ($private_sn > 0) {
            return [$url, XOOPS_ROOT_PATH . "/uploads/tad_private_{$private_sn}.zip"];
        }

        $allowed_prefixes = [$source . '/uploads/tad_modules/file/'];
        if ('tad_adm' === $dirname) {
            $allowed_prefixes[] = 'https://campus-xoops.tn.edu.tw/uploads/tad_modules/file/';
        }

        foreach (array_unique($allowed_prefixes) as $prefix) {
            if (0 === strpos($url, $prefix)) {
                $filename = substr($url, strlen($prefix));
                if (preg_match('/^[a-zA-Z0-9._-]+\.zip$/D', $filename) && false === strpos($filename, '..')) {
                    return [$url, XOOPS_ROOT_PATH . '/uploads/' . $filename];
                }
            }
        }

        error_log('[tad_adm] SECURITY: invalid package download link blocked: ' . $url);
        return null;
    }

    /**
     * 確保路徑在 XOOPS_ROOT_PATH 之內（防止路徑穿越）。
     * 回傳正規化後的路徑；若不合法則回傳 null。
     */
    private static function sanitize_path(string $path): ?string
    {
        if ('' === $path || false !== strpos($path, "\0")) {
            error_log("[tad_adm] SECURITY: invalid path blocked: " . $path);
            return null;
        }

        $root = rtrim(str_replace('\\', '/', XOOPS_ROOT_PATH), '/');
        $win  = DIRECTORY_SEPARATOR === '\\';
        $real = realpath($path);

        if ($real === false) {
            // 目標尚不存在，先拒絕 '..' 區段再檢查前綴
            $normalized = rtrim(str_replace('\\', '/', $path), '/');
            if (in_array('..', explode('/', $normalized), true)) {
                error_log("[tad_adm] SECURITY: path traversal attempt blocked: " . $path);
                return null;
            }
            $check_norm = $win ? strtolower($normalized) : $normalized;
            $check_root = $win ? strtolower($root) : $root;
            if (strpos($check_norm, $check_root . '/') === 0) {
                return $normalized;
            }
            error_log("[tad_adm] SECURITY: path traversal attempt blocked: " . $path);
            return null;
        }

        $real       = str_replace('\\', '/', $real);
        $check_real = $win ? strtolower($real) : $real;
        $check_root = $win ? strtolower($root) : $root;

        if (strpos($check_real . '/', $check_root . '/') !== 0) {
            error_log("[tad_adm] SECURITY: path traversal attempt blocked: " . $path);
            return null;
        }

        return $real;
    }

    //素材相關動作
    public static function do_other($file_link, $update_sn, $module_sn, $act = 'install_other', $ssh = '')
    {
        global $xoopsTpl;

        $fail_url = $_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean';
        $module_sn = (int) $module_sn;
        if ($module_sn <= 0 || empty($file_link)) {
            redirect_header($fail_url, 10, sprintf(_MA_TADADM_INVALID_PACKAGE_DIR, htmlspecialchars((string) $module_sn, ENT_QUOTES)));
        }
        if (empty($ssh) && (!is_writable(XOOPS_ROOT_PATH) || \Xmf\Request::getInt('force_ssh'))) {
            $xoopsTpl->assign('action', 'main.php');
            $xoopsTpl->assign('now_op', 'login_form');
            $xoopsTpl->assign('dirname', '');
            $xoopsTpl->assign('act', $act);
            $xoopsTpl->assign('update_sn', $update_sn);
            $xoopsTpl->assign('module_sn', $module_sn);
            $xoopsTpl->assign('file_link', $file_link);
            $xoopsTpl->assign('tad_adm_ssh_id', $_SESSION['tad_adm_ssh_id'] ?? '');
            $xoopsTpl->assign('tad_adm_ssh_passwd', '');
            $xoopsTpl->assign('has_cached_ssh_passwd', self::has_cached_ssh_password());
            $xoopsTpl->assign('token_html', isset($GLOBALS['xoopsSecurity']) && is_object($GLOBALS['xoopsSecurity']) ? $GLOBALS['xoopsSecurity']->getTokenHTML() : '');
            return;
        }

        $TadAmModuleConfig = self::get_adm_config();

        $orig_link         = $file_link;
        $resolved_download = self::resolve_package_download((string) $file_link, (string) ($TadAmModuleConfig['source'] ?? ''));
        if (null === $resolved_download) {
            self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars((string) $file_link, ENT_QUOTES, 'UTF-8')));
        }
        list($file_link, $new_file) = $resolved_download;

        self::prepare_package_directory(XOOPS_ROOT_PATH . '/uploads/tad_adm', $fail_url);
        UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_DOWNLOADING', 'Downloading...'));
        self::copyemz($file_link, $new_file, $update_sn);

        if (!is_file($new_file)) {
            self::redirect_after_progress($_SERVER['PHP_SELF'] . '?tad_adm_tpl=clean', 3, sprintf(_MA_TADADM_DL_FAIL, htmlspecialchars($file_link, ENT_QUOTES, 'UTF-8')));
        }

        $work_path = XOOPS_ROOT_PATH . "/uploads/tad_adm/$module_sn";
        UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_EXTRACTING', 'Extracting...'));
        if (is_dir($work_path) && !Utility::delete_directory($work_path)) {
            self::redirect_after_progress($fail_url, 15, sprintf(_MA_TADADM_EXTRACT_FAIL, htmlspecialchars($work_path, ENT_QUOTES)));
        }
        self::prepare_package_directory($work_path, $fail_url);

        $extracted = self::extract_zip($new_file, $work_path . '/');
        if (!$extracted) {
            self::redirect_after_progress($fail_url, 15, sprintf(_MA_TADADM_EXTRACT_FAIL, htmlspecialchars($work_path, ENT_QUOTES)));
        }

        $manifest = $work_path . '/upgrade.json';
        if (is_file($manifest)) {
            try {
                $steps = UpgradeManifest::load($manifest, [
                    'ROOT' => XOOPS_ROOT_PATH, 'VAR' => XOOPS_VAR_PATH, 'LIB' => XOOPS_PATH,
                    'WORK' => $work_path, 'NEW_FILE' => $new_file, 'SN' => $module_sn,
                ]);
            } catch (\RuntimeException $e) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_MANIFEST_INVALID, htmlspecialchars($e->getMessage(), ENT_QUOTES)));
            }
        } elseif (!empty($ssh)) {
            $script = $work_path . '/ssh.txt';
            $contents = is_file($script) ? file_get_contents($script) : false;
            if (false === $contents) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, htmlspecialchars($script, ENT_QUOTES)));
            }
            $script_path = $work_path . '/upgrade.sh';
            $contents = str_replace(['XOOPS_ROOT_PATH', 'XOOPS_VAR_PATH', 'XOOPS_PATH', 'NEW_FILE', 'MODULE_SN', "\r\n", "\r"], [XOOPS_ROOT_PATH, XOOPS_VAR_PATH, XOOPS_PATH, $new_file, (string) $module_sn, "\n", "\n"], $contents);
            if (false === file_put_contents($script_path, "#!/bin/sh\nset -e\n" . $contents)) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, htmlspecialchars($script_path, ENT_QUOTES)));
            }
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_OVERWRITING', 'Overwriting...'));
            self::run_ssh_command($ssh, 'sh ' . escapeshellarg($script_path) . ' 2>&1', $fail_url);
        } else {
            $script = $work_path . '/go.txt';
            if (!is_readable($script)) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, htmlspecialchars($script, ENT_QUOTES)));
            }
        }

        if (isset($steps) && !empty($ssh)) {
            $script_path = $work_path . '/upgrade.sh';
            if (false === file_put_contents($script_path, UpgradeManifest::to_shell($steps))) {
                self::redirect_after_progress($fail_url, 10, sprintf(_MA_TADADM_SCRIPT_NOT_FOUND, htmlspecialchars($script_path, ENT_QUOTES)));
            }
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_OVERWRITING', 'Overwriting...'));
            $output = self::run_ssh_command($ssh, 'sh ' . escapeshellarg($script_path) . ' 2>&1', $fail_url);
            [, $warnings] = UpgradeManifest::parse_shell_output($output);
            if ($warnings) {
                self::redirect_after_progress('main.php', 15, sprintf(_MA_TADADM_UPGRADE_WARN, htmlspecialchars(implode('; ', $warnings), ENT_QUOTES)));
            }
        } elseif (empty($ssh)) {
            $preflight = isset($steps) ? UpgradeManifest::preflight($steps, XOOPS_ROOT_PATH) : self::preflight_go_scan($script, $new_file, $module_sn);
            if ($preflight['count'] > 0) {
                $force_link = $_SERVER['PHP_SELF'] . '?' . http_build_query(['op' => $act, 'file_link' => $orig_link, 'update_sn' => $update_sn, 'module_sn' => $module_sn, 'force_ssh' => 1, 'tad_adm_tpl' => 'clean', self::INSTALL_TOKEN_NAME . '_REQUEST' => self::install_token()]);
                self::redirect_after_progress($fail_url, 30, self::preflight_message($preflight) . '<br><a href="' . htmlspecialchars($force_link, ENT_QUOTES) . '">SSH</a>');
            }
            UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_OVERWRITING', 'Overwriting...'));
            $report = isset($steps) ? UpgradeManifest::run_php($steps) : self::execute_go_instructions($script, $new_file, $module_sn);
            $errors = isset($steps) ? $report['errors'] : $report['copy'];
            if ($errors) {
                self::redirect_after_progress($fail_url, 30, sprintf(_MA_TADADM_COPY_FAIL, count($errors), self::format_path_list($errors, 10)));
            }
            if (!isset($steps)) {
                $warnings = self::go_warnings($report);
            } else {
                $warnings = [];
                foreach ($report['warnings'] as [$n, $op, $count, $sample]) {
                    $warnings[] = sprintf(_MA_TADADM_WARN_STEP, $n, $op, $count, htmlspecialchars($sample, ENT_QUOTES));
                }
                $warnings = implode('; ', $warnings);
            }
            if ('' !== $warnings) {
                self::redirect_after_progress('main.php', 15, sprintf(_MA_TADADM_UPGRADE_WARN, $warnings));
            }
        }

        UpgradeProgress::update(self::ssh_status_label('_MA_TADADM_SSH_STATUS_FINISHING', 'Finishing...'));
        UpgradeProgress::resumeSession();
        return true;
    }
}
