<?php
/**
 * @package     Cybersalt.Plugin
 * @subpackage  System.CsOsMembershipPlanStyles
 *
 * @copyright   (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace Cybersalt\Plugin\System\CsOsMembershipPlanStyles\Field;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\CsOsMembershipPlanStyles\Helper\SupportHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * The Support tab's message form (Joomla-Brain wishlist: "Support Screen With
 * a Message Form"). A plugin has no admin screen of its own, so the form sits
 * on the plugin's Support tab. It lives inside Joomla's plugin edit form, so
 * its inputs carry no name (they are never saved with the settings) and it
 * posts with fetch() to com_ajax, which runs
 * CsOsMembershipPlanStyles::onAjaxCsosmembershipplanstyles().
 */
final class SupportformField extends FormField
{
    protected $type = 'Supportform';

    public function renderField($options = [])
    {
        return $this->hidden ? '' : $this->getInput();
    }

    protected function getInput()
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = static fn (string $key): string => htmlspecialchars(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_' . $key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $params  = SupportHelper::getParams();
        $to      = SupportHelper::getSupportEmail($params);
        $formUrl = SupportHelper::getSupportUrl($params);
        $user    = Factory::getApplication()->getIdentity();
        $replyTo = $user ? (string) $user->email : '';
        $id      = 'csosm-support';

        $endpoint = Uri::base() . 'index.php?option=com_ajax&plugin=csosmembershipplanstyles&group=system&format=json';
        $token    = Session::getFormToken();

        $types = '';
        foreach (SupportHelper::MESSAGE_TYPES as $type) {
            $types .= '<option value="' . $e($type) . '">' . $t('TYPE_' . strtoupper($type)) . '</option>';
        }

        $details = '';
        foreach (SupportHelper::getDetails($params) as $label => $value) {
            $details .= '<dt class="col-sm-4">' . $e($label) . '</dt><dd class="col-sm-8">' . $e($value) . '</dd>';
        }

        $links = '<li><a href="' . $e(SupportHelper::README_URL) . '" target="_blank" rel="noopener noreferrer">' . $t('LINK_README') . '</a></li>'
            . '<li><a href="' . $e(SupportHelper::CHANGELOG_URL) . '" target="_blank" rel="noopener noreferrer">' . $t('LINK_CHANGELOG') . '</a></li>'
            . '<li><a href="' . $e(SupportHelper::ISSUES_URL) . '" target="_blank" rel="noopener noreferrer">' . $t('LINK_ISSUES') . '</a></li>';

        if ($formUrl !== '') {
            $links .= '<li><a href="' . $e($formUrl) . '" target="_blank" rel="noopener noreferrer">' . $t('LINK_FORM') . '</a></li>';
        }

        $recipient = $to !== ''
            ? Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_RECIPIENT', $to)
            : Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_NO_RECIPIENT');
        $disabled  = $to === '' ? ' disabled' : '';

        // com_ajax only reaches an enabled plugin, so say so instead of
        // letting the form fail with a generic error.
        if (!PluginHelper::isEnabled('system', 'csosmembershipplanstyles')) {
            $recipient = Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_DISABLED');
            $disabled  = ' disabled';
        }

        $config = json_encode([
            'endpoint' => $endpoint,
            'token'    => $token,
            'sending'  => Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_SENDING'),
            'failed'   => Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_REQUEST') . ' ' . SupportHelper::getContactSentence($params),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return <<<HTML
<div class="csosm-support mt-4" id="{$id}">
    <h3 class="h5 mb-3">{$t('FORM_HEADING')}</h3>
    <!-- mt-0: Atum pulls an alert up 16px, over the heading. -->
    <div class="alert alert-info mt-0">{$t('FREE_NOTE')}</div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="mb-3">
                <label class="form-label" for="{$id}-type">{$t('TYPE_LABEL')}</label>
                <select class="form-select" id="{$id}-type" data-csosm="type">{$types}</select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="{$id}-subject">{$t('SUBJECT_LABEL')}</label>
                <input type="text" class="form-control" id="{$id}-subject" data-csosm="subject" maxlength="150" autocomplete="off">
            </div>
            <div class="mb-3">
                <label class="form-label" for="{$id}-message">{$t('MESSAGE_LABEL')}</label>
                <textarea class="form-control" id="{$id}-message" data-csosm="message" rows="7" maxlength="20000"></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label" for="{$id}-replyto">{$t('REPLYTO_LABEL')}</label>
                <input type="email" class="form-control" id="{$id}-replyto" data-csosm="reply_to" value="{$e($replyTo)}" autocomplete="email">
            </div>
            <p class="form-text">{$e($recipient)}</p>
            <button type="button" class="btn btn-primary" data-csosm="send"{$disabled}>{$t('SEND')}</button>
            <div class="mt-3" data-csosm="result" role="status" aria-live="polite"></div>
        </div>
        <div class="col-lg-5">
            <h4 class="h6">{$t('DETAILS_HEADING')}</h4>
            <p class="small text-body-secondary">{$t('DETAILS_NOTE')}</p>
            <dl class="row small mb-4">{$details}</dl>
            <h4 class="h6">{$t('LINKS_HEADING')}</h4>
            <ul class="small">{$links}</ul>
        </div>
    </div>
</div>
<script>
(function () {
    var cfg  = {$config};
    var root = document.getElementById('{$id}');
    if (!root || root.dataset.ready) { return; }
    root.dataset.ready = '1';

    var get    = function (name) { return root.querySelector('[data-csosm="' + name + '"]'); };
    var button = get('send');
    var result = get('result');

    // These inputs sit inside Joomla's plugin form: Enter must not submit it.
    root.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') { ev.preventDefault(); }
    });

    var show = function (ok, text, copy) {
        result.textContent = '';
        var box = document.createElement('div');
        box.className = 'alert mt-0 ' + (ok ? 'alert-success' : 'alert-danger');
        box.textContent = text;
        result.appendChild(box);
        if (copy) {
            var area = document.createElement('textarea');
            area.className = 'form-control font-monospace small';
            area.rows = 10;
            area.readOnly = true;
            area.value = copy;
            result.appendChild(area);
        }
    };

    button.addEventListener('click', function () {
        var body = new FormData();
        ['type', 'subject', 'message', 'reply_to'].forEach(function (name) { body.append(name, get(name).value); });
        body.append(cfg.token, '1');

        button.disabled = true;
        result.textContent = cfg.sending;

        fetch(cfg.endpoint, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                var data = json && json.success && Array.isArray(json.data) ? json.data[0] : null;
                if (!data) { show(false, (json && json.message) || cfg.failed, ''); return; }
                show(!!data.ok, data.message || '', data.copy || '');
                if (data.ok) { get('subject').value = ''; get('message').value = ''; }
            })
            .catch(function () { show(false, cfg.failed, ''); })
            .finally(function () { button.disabled = false; });
    });
})();
</script>
HTML;
    }
}
