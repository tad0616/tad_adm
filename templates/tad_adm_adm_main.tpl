<div class="container-fluid">
    <{if $now_op|default:''=="login_form"}>
        <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_ssh_login_form.tpl"}>
    <{elseif $now_op|default:''=="theme_delete_complete"}>
        <div class="alert alert-success" role="status">
            <{$deleted_theme|default:''|escape:'html'}> <{$smarty.const._MA_TADADM_THEME_DELETE_OK}>
        </div>
        <a href="main.php" class="btn btn-primary" id="theme-delete-close"><{$smarty.const._MA_TADADM_THEME_DELETE_CLOSE}></a>
        <script>
            document.getElementById('theme-delete-close').addEventListener('click', function (event) {
                if (window.parent !== window) {
                    if (window.parent.TadGLightbox && typeof window.parent.TadGLightbox.close === 'function') {
                        event.preventDefault();
                        window.parent.TadGLightbox.close();
                    } else if (window.parent.jQuery && window.parent.jQuery.fancybox && typeof window.parent.jQuery.fancybox.close === 'function') {
                        event.preventDefault();
                        window.parent.jQuery.fancybox.close();
                    }
                }
            });
        </script>
    <{else}>
        <script src="<{$xoops_url}>/modules/tad_adm/js/module_update_guard.js?v=2026112501"
                data-wait-message="<{$smarty.const._MA_TADADM_MODULE_UPDATE_WAIT|escape:'html'}>"></script>
        <div id="modTab">
            <ul class="resp-tabs-list vert">
                <{if $all_install.upgrade|default:false or $all_install.unable|default:false}>
                    <li><{$smarty.const._MA_TADADM_NEED_UPGRADE}></li>
                <{/if}>
                <li><{$smarty.const._MA_TADADM_INSTALLED_ITEM}></li>
                <{if $all_uninstall.module|default:false}><li><{$smarty.const._MA_TADADM_ENABLE_MODS}></li><{/if}>
                <{if $all_uninstall.adm_tpl|default:false}><li><{$smarty.const._MA_TADADM_ENABLE_ADM}></li><{/if}>
                <{if $all_uninstall.theme|default:false}><li><{$smarty.const._MA_TADADM_ENABLE_THEME}></li><{/if}>
                <{if $all_uninstall.block|default:false}><li><{$smarty.const._MA_TADADM_ENABLE_BLOCK}></li><{/if}>
                <{if $all_uninstall.other|default:false}><li><{$smarty.const._MA_TADADM_ENABLE_OTHER}></li><{/if}>
            </ul>

            <div class="resp-tabs-container vert">
                <{if $all_install.upgrade|default:false or $all_install.unable|default:false}>
                    <div>
                        <!-- 需升級 -->
                        <{if $all_install.upgrade|default:false}>
                            <{foreach from=$all_install.upgrade key=kind item=items}>
                                <!-- 使用中 -->
                                <{if $items.1|default:false}>
                                    <h2 class="mod_head"><{$kind|default:''}></h2>
                                    <table class="footable">
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                    <{foreach from=$items.1 key=dirname item=mod}>
                                        <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                    <{/foreach}>
                                    </table>
                                <{/if}>

                                <!-- 關閉中 -->
                                <{if $items.0|default:false}>
                                    <h2 class="mod_head"><{$kind|default:''}><{$smarty.const._MA_TADADM_CLOSED}></h2>
                                    <table class="footable">
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                    <{foreach from=$items.0 key=dirname item=mod}>
                                        <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                    <{/foreach}>
                                    </table>
                                <{/if}>
                            <{/foreach}>
                        <{/if}>

                        <!-- 無法升級 -->
                        <{if $all_install.unable|default:false}>
                            <{foreach from=$all_install.unable key=kind item=items}>
                                <!-- 使用中 -->
                                <{if $items.1|default:false}>
                                    <h2 class="mod_head"><{$kind|default:''}></h2>
                                    <table class="footable">
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                    <{foreach from=$items.1 item=mod}>
                                        <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                    <{/foreach}>
                                    </table>
                                <{/if}>

                                <!-- 關閉中 -->
                                <{if $items.0|default:false}>
                                    <h2 class="mod_head"><{$kind|default:''}><{$smarty.const._MA_TADADM_CLOSED}></h2>
                                    <table class="footable">
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                    <{foreach from=$items.0 item=mod}>
                                        <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                    <{/foreach}>
                                    </table>
                                <{/if}>
                            <{/foreach}>
                        <{/if}>
                    </div>
                <{/if}>

                <div>
                    <{foreach from=$all_install.latest|default:[] key=kind item=items}>
                        <!-- 使用中 -->
                        <{if $items.1|default:false}>
                            <h2 class="mod_head"><{$kind|default:''}></h2>
                            <table class="footable">
                            <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                            <{foreach from=$items.1 item=mod}>
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                            <{/foreach}>
                            </table>
                        <{/if}>

                        <!-- 關閉中 -->
                        <{if $items.0|default:false}>
                            <h2 class="mod_head"><{$kind|default:''}><{$smarty.const._MA_TADADM_CLOSED}></h2>
                            <table class="footable">
                            <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                            <{foreach from=$items.0 item=mod}>
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                            <{/foreach}>
                            </table>
                        <{/if}>
                    <{/foreach}>
                </div>

                <!-- 可安裝模組 -->
                <{if $all_uninstall.module|default:false}>
                    <div>
                        <{if $all_uninstall.module.install|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_MODS}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.module.install item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>

                        <{if $all_uninstall.module.unable|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_MODS}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.module.unable item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>
                    </div>
                <{/if}>

                <!-- 可安裝後台 -->
                <{if $all_uninstall.adm_tpl|default:false}>
                    <div>
                        <{if $all_uninstall.adm_tpl.install|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_ADM}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.adm_tpl.install item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>

                        <{if $all_uninstall.adm_tpl.unable|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_ADM}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.adm_tpl.unable item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>
                    </div>
                <{/if}>

                <{if $all_uninstall.theme|default:false}>
                    <div>
                        <{if $all_uninstall.theme.install|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_THEME}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.theme.install item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>

                        <{if $all_uninstall.theme.unable|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_THEME}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.theme.unable item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>
                    </div>
                <{/if}>

                <{if $all_uninstall.block|default:false}>
                    <div>
                        <{if $all_uninstall.block.install|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_BLOCK}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.block.install item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>

                        <{if $all_uninstall.block.unable|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_BLOCK}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.block.unable item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>
                    </div>
                <{/if}>

                <{if $all_uninstall.other|default:false}>
                    <div>
                        <{if $all_uninstall.other.install|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_OTHER}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.other.install item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>

                        <{if $all_uninstall.other.unable|default:false}>
                            <h2 class="mod_head"><{$smarty.const._MA_TADADM_ENABLE_OTHER}></h2>
                            <table class="footable">
                                <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_thead.tpl"}>
                                <{foreach from=$all_uninstall.other.unable item=mod}>
                                    <{include file="$xoops_rootpath/modules/tad_adm/templates/sub_modules_list.tpl"}>
                                <{/foreach}>
                            </table>
                        <{/if}>
                    </div>
                <{/if}>
            </div>
        </div>
    <{/if}>
</div>