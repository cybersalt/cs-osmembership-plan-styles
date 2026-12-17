<?php

/**
 * @package     Cybersalt.Plugin
 * @subpackage  System.CsOsMembershipPlanStyles
 *
 * @copyright   (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace Cybersalt\Plugin\System\CsOsMembershipPlanStyles\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Support details: the saved support contact (Joomla-Brain "Built-In Support
 * Area"), the sentence every "contact support" message uses, and the site
 * details that go along with a message from the Support tab. Used by
 * SupportformField (what the admin sees) and by the plugin's com_ajax handler
 * (what gets sent), so both always match.
 */
final class SupportHelper
{
    public const DEFAULT_EMAIL = 'support@cybersalt.com';

    public const DEFAULT_URL = 'https://www.cybersalt.com/services/support-request-form';

    public const DEFAULT_LABEL = 'Cybersalt support';

    public const README_URL = 'https://github.com/cybersalt/cs-osmembership-plan-styles#readme';

    public const CHANGELOG_URL = 'https://github.com/cybersalt/cs-osmembership-plan-styles/blob/main/CHANGELOG.md';

    public const ISSUES_URL = 'https://github.com/cybersalt/cs-osmembership-plan-styles/issues';

    public const MESSAGE_TYPES = ['bug', 'feature', 'question', 'idea', 'other'];

    /**
     * The plugin's saved settings (not what is typed in the form but not saved yet).
     */
    public static function getParams(): Registry
    {
        $plugin = PluginHelper::getPlugin('system', 'csosmembershipplanstyles');

        if (\is_object($plugin)) {
            return new Registry($plugin->params ?? '');
        }

        // PluginHelper only knows enabled plugins: read the row so a disabled
        // plugin's Support tab still shows its saved contact.
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('csosmembershipplanstyles'));

            return new Registry((string) $db->setQuery($query)->loadResult());
        } catch (\Throwable $e) {
            return new Registry();
        }
    }

    /**
     * The saved support email if it is a valid address, else ''.
     */
    public static function getSupportEmail(Registry $params): string
    {
        $email = trim((string) $params->get('support_email', self::DEFAULT_EMAIL));

        return MailHelper::isEmailAddress($email) ? $email : '';
    }

    /**
     * The saved support URL if it is an http(s) address, else ''.
     */
    public static function getSupportUrl(Registry $params): string
    {
        $url = trim((string) $params->get('support_url', self::DEFAULT_URL));

        return preg_match('#^https?://[^\s"\'<>]+$#i', $url) ? $url : '';
    }

    /**
     * How messages refer to support, e.g. "Cybersalt support".
     */
    public static function getSupportLabel(Registry $params): string
    {
        $label = trim(preg_replace('/\p{C}+/u', ' ', (string) $params->get('support_label', self::DEFAULT_LABEL)) ?? '');

        return $label !== '' ? mb_substr($label, 0, 100) : self::DEFAULT_LABEL;
    }

    /**
     * "Please contact Cybersalt support (email / url) for help." (plain text,
     * escape it where it is printed).
     */
    public static function getContactSentence(Registry $params): string
    {
        $label = self::getSupportLabel($params);
        $parts = array_filter([self::getSupportEmail($params), self::getSupportUrl($params)]);

        return $parts === []
            ? Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_CONTACT', $label)
            : Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_CONTACT_WITH', $label, implode(' / ', $parts));
    }

    /**
     * Site details sent with a message: label => value. Nothing secret.
     *
     * @return array<string, string>
     */
    public static function getDetails(Registry $params): array
    {
        $plans = $params->get('premium_plan_ids', []);
        $plans = \is_array($plans) || \is_object($plans) ? array_filter(array_map('intval', (array) $plans)) : array_filter([(int) $plans]);

        return [
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_SITE')   => rtrim(Uri::root(), '/'),
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_PLUGIN') => self::getVersion('plugin', 'csosmembershipplanstyles', 'system'),
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_OSM')    => self::getVersion('component', 'com_osmembership', ''),
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_JOOMLA') => JVERSION,
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_PHP')    => PHP_VERSION,
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAIL_PLANS')  => (string) \count($plans),
        ];
    }

    /**
     * An installed extension's version from its manifest cache, or "-".
     */
    private static function getVersion(string $type, string $element, string $folder): string
    {
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote($type))
                ->where($db->quoteName('element') . ' = ' . $db->quote($element));

            if ($folder !== '') {
                $query->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
            }

            $cache = json_decode((string) $db->setQuery($query)->loadResult(), true);

            return \is_array($cache) && !empty($cache['version']) ? (string) $cache['version'] : '-';
        } catch (\Throwable $e) {
            return '-';
        }
    }
}
