<{if $action|default:'' == 'xoops.php' && $act|default:'' == 'upgrade'}>
    <div id="ssh-upgrade-progress" class="alert alert-info" role="status" aria-live="polite" tabindex="-1" hidden
         data-progress-error="<{$smarty.const._MA_TADADM_PROGRESS_UNAVAILABLE|escape:'html'}>"
         data-progress-wait="<{$smarty.const._MA_TADADM_XOOPS_UPGRADE_WAIT|escape:'html'}>"
         data-progress-steps="<{$smarty.const._MA_TADADM_PROGRESS_STEPS|escape:'html'}>"
         data-progress-position="<{$smarty.const._MA_TADADM_PROGRESS_POSITION|escape:'html'}>"
         data-progress-elapsed="<{$smarty.const._MA_TADADM_PROGRESS_ELAPSED|escape:'html'}>"
         data-progress-limit="<{$smarty.const._MA_TADADM_PROGRESS_PHP_LIMIT|escape:'html'}>"
         data-progress-unlimited="<{$smarty.const._MA_TADADM_PROGRESS_PHP_UNLIMITED|escape:'html'}>"
         data-progress-limit-unavailable="<{$smarty.const._MA_TADADM_PROGRESS_PHP_LIMIT_UNAVAILABLE|escape:'html'}>"
         data-progress-back="<{$smarty.const._MA_TADADM_UPGRADE_BACK|escape:'html'}>"></div>
<{/if}>
<div id="ssh-login-content">
<h2><{$smarty.const._MA_TADADM_SSH_ID}></h2>
<div class="well card card-body bg-light m-1 d-flex align-items-stretch">
    <form action="<{$action|default:''|escape:'html'}>" method="post" class="form-horizontal" role="form">
        <div class="form-group row mb-3">
            <label class="col-md-2 col-form-label text-md-right text-md-end control-label">
            <{$smarty.const._MA_TADADM_SSH_ID}><{$smarty.const._TAD_FOR}>
            </label>
            <div class="col-md-10">
            <input type="text" name="ssh_id" placeholder="<{$smarty.const._MA_TADADM_SSH_ID|escape:'html'}>" class="form-control" value="<{$tad_adm_ssh_id|default:''|escape:'html'}>" autocomplete="username">
            </div>
        </div>
        <div class="form-group row mb-3">
            <label class="col-md-2 col-form-label text-md-right text-md-end control-label">
            <{$smarty.const._MA_TADADM_SSH_PASS}><{$smarty.const._TAD_FOR}>
            </label>
            <div class="col-md-10">
            <input type="password" name="ssh_passwd" placeholder="<{if $has_cached_ssh_passwd|default:false}><{$smarty.const._MA_TADADM_SSH_PASS_CACHED_PLACEHOLDER|escape:'html'}><{else}><{$smarty.const._MA_TADADM_SSH_PASS|escape:'html'}><{/if}>" class="form-control" autocomplete="current-password">
            <{if $has_cached_ssh_passwd|default:false}>
                <div class="form-text text-success mt-1"><{$smarty.const._MA_TADADM_SSH_PASS_CACHED|escape:'html'}></div>
            <{/if}>
            </div>
        </div>


        <div class="text-center">
            <{$token_html|default:''}>
            <input type="hidden" name="ssh_host" value="127.0.0.1" >
            <input type="hidden" name="file_link" value="<{$file_link|default:''|escape:'html'}>">
            <input type="hidden" name="dirname" value="<{$dirname|default:''|escape:'html'}>">
            <input type="hidden" name="act" value="<{$act|default:''|escape:'html'}>">
            <input type="hidden" name="update_sn" value="<{$update_sn|default:''|escape:'html'}>">
            <input type="hidden" name="module_sn" value="<{$module_sn|default:''|escape:'html'}>">
            <input type="hidden" name="xoops_sn" value="<{$xoops_sn|default:''|escape:'html'}>">
            <input type="hidden" name="upgrade_progress_token" value="<{$upgrade_progress_token|default:''|escape:'html'}>">
            <input type="hidden" name="tad_adm_tpl" value="clean">
            <input type="hidden" name="op" value="ssh_login">
            <button type="submit" id="ssh-login-submit" class="btn btn-primary"><{$smarty.const._MA_TADADM_LOGIN}>SSH</button>
            <{if $has_cached_ssh_passwd|default:false}>
                <button type="submit" name="clear_ssh_cache" value="1" formnovalidate class="btn btn-outline-secondary ms-2"><{$smarty.const._MA_TADADM_SSH_PASS_CLEAR|escape:'html'}></button>
            <{/if}>
        </div>
    </form>
</div>
<{if $ssh_preflight_message|default:''}>
    <div class="alert alert-warning"><{$ssh_preflight_message}></div>
<{/if}>
</div>
<{if $action|default:'' == 'xoops.php' && $act|default:'' == 'upgrade'}>
    <div id="ssh-upgrade-uncertain" class="alert alert-warning" role="alert" hidden>
        <{$smarty.const._MA_TADADM_SSH_RESPONSE_UNCERTAIN|escape:'html'}>
        <a href="<{$xoops_url|escape:'html'}>/upgrade/" target="_top"><{$smarty.const._MA_TADADM_UPGRADE_OPEN|escape:'html'}></a>
    </div>
    <div id="ssh-upgrade-confirmed" hidden></div>
    <iframe id="ssh-upgrade-result" name="ssh-upgrade-result" title="<{$smarty.const._MA_TADADM_SSH_UPGRADE_RESULT|escape:'html'}>"
            style="width: 100%; min-height: 420px; border: 0" hidden></iframe>
    <script src="<{$xoops_url}>/modules/tad_adm/js/xoops_upgrade_progress.js?v=2026120602"></script>
    <script>
        (function () {
            var form = document.querySelector('#ssh-login-content form');
            var status = document.getElementById('ssh-upgrade-progress');
            if (!window.tadAdmUpgradeProgress || typeof window.tadAdmUpgradeProgress.bindSshForm !== 'function') {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    status.hidden = false;
                    status.textContent = '<{$smarty.const._MA_TADADM_SSH_PROGRESS_LOAD_FAIL|escape:"javascript"}>';
                });
                status.hidden = false;
                status.textContent = '<{$smarty.const._MA_TADADM_SSH_PROGRESS_LOAD_FAIL|escape:"javascript"}>';
                return;
            }
            window.tadAdmUpgradeProgress.bindSshForm(
                form,
                document.getElementById('ssh-login-content'),
                status,
                document.getElementById('ssh-upgrade-result'),
                document.getElementById('ssh-upgrade-uncertain'),
                'upgrade_progress.php',
                document.getElementById('ssh-upgrade-confirmed')
            );
        }());
    </script>
<{else}>
    <span id="ssh-login-status-live" class="visually-hidden" role="status" aria-live="polite"></span>
    <script src="<{$xoops_url}>/modules/tad_adm/js/xoops_upgrade_progress.js?v=2026120602"></script>
    <script>
        (function () {
            var form = document.querySelector('#ssh-login-content form');
            var submitBtn = document.getElementById('ssh-login-submit');
            var liveRegion = document.getElementById('ssh-login-status-live');
            var connectingText = '<{$smarty.const._MA_TADADM_SSH_STATUS_CONNECTING|escape:"javascript"}>';
            if (!form || !submitBtn) {
                return;
            }
            if (window.tadAdmUpgradeProgress && typeof window.tadAdmUpgradeProgress.bindSshButton === 'function') {
                window.tadAdmUpgradeProgress.bindSshButton(
                    form,
                    submitBtn,
                    'upgrade_progress.php',
                    connectingText,
                    liveRegion
                );
                return;
            }
            form.addEventListener('submit', function (event) {
                if (event.submitter && event.submitter.name === 'clear_ssh_cache') {
                    return;
                }
                submitBtn.disabled = true;
                submitBtn.setAttribute('aria-busy', 'true');
                submitBtn.textContent = connectingText;
            });
        }());
    </script>
<{/if}>