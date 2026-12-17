<?php

/**
 * @package     Cybersalt.Plugin
 * @subpackage  System.CsOsMembershipPlanStyles
 *
 * @copyright   (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace Cybersalt\Plugin\System\CsOsMembershipPlanStyles\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\CsOsMembershipPlanStyles\Helper\SupportHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

/**
 * Highlights OS Membership directory entries for members on selected plans by
 * adding a configurable CSS class to every `<a>` link to those members.
 */
class CsOsMembershipPlanStyles extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * Web Asset Manager name of the plugin's own stylesheet
     * (media/plg_system_csosmembershipplanstyles/css/plugin.css).
     */
    private const STYLE_ASSET = 'plg_system_csosmembershipplanstyles.plugin';

    /**
     * Class added next to the configured one when "Make links bold" is on;
     * plugin.css makes it bold.
     */
    private const BOLD_CLASS = 'cs-osm-plan-bold';

    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeCompileHead' => 'onBeforeCompileHead',
            'onAfterRender'       => 'onAfterRender',
            // Support tab message form (SupportformField) posts here via com_ajax.
            'onAjaxCsosmembershipplanstyles' => 'onAjaxCsosmembershipplanstyles',
        ];
    }

    /**
     * Adds the plugin's stylesheet, then the Styling-tab options and the
     * Custom CSS as an inline style that depends on it (so it loads after it
     * and wins), through the Web Asset Manager.
     */
    public function onBeforeCompileHead(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site') || $this->getConfiguredPlanIds() === []) {
            return;
        }

        $document = $app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $inline = $this->buildInlineCss($this->getSanitisedClassName());

        if (!$this->boldIsOn() && $inline === '') {
            return;
        }

        $wa = $document->getWebAssetManager();

        if (!$wa->assetExists('style', self::STYLE_ASSET)) {
            $wa->registerStyle(self::STYLE_ASSET, 'plg_system_csosmembershipplanstyles/plugin.css', ['version' => 'auto']);
        }

        $wa->useStyle(self::STYLE_ASSET);

        if ($inline !== '') {
            $wa->addInlineStyle($inline, ['name' => self::STYLE_ASSET . '.custom'], [], [self::STYLE_ASSET]);
        }
    }

    public function onAfterRender(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $planIds = $this->getConfiguredPlanIds();

        if ($planIds === []) {
            return;
        }

        $body = $app->getBody();

        if ($body === '' || stripos($body, 'view=member') === false) {
            return;
        }

        $memberIds = $this->getMemberIdsForPlans($planIds);

        if ($memberIds === []) {
            return;
        }

        $classes = [$this->getSanitisedClassName()];

        if ($this->boldIsOn()) {
            $classes[] = self::BOLD_CLASS;
        }

        $app->setBody($this->addClassesToMemberLinks($body, $memberIds, $classes));
    }

    /**
     * Sends the Support tab's message to the saved support email through
     * Joomla's mailer. Administrator only, form token required, and only for
     * users who may edit plugin settings. Returns ['ok', 'message', 'copy'];
     * when the site's mail fails, 'copy' holds the full text so the user can
     * send it some other way.
     */
    public function onAjaxCsosmembershipplanstyles(Event $event): void
    {
        $result = $this->handleSupportMessage();

        if ($event instanceof AjaxEvent) {
            $event->addResult($result);
        }
    }

    /**
     * @return array{ok: bool, message: string, copy: string}
     */
    private function handleSupportMessage(): array
    {
        $this->loadLanguage();

        $app    = $this->getApplication();
        $params = SupportHelper::getParams();
        $fail   = static fn (string $message, string $copy = ''): array => ['ok' => false, 'message' => $message, 'copy' => $copy];

        if ($app === null || !$app->isClient('administrator')) {
            return $fail(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_ACCESS'));
        }

        $user = $app->getIdentity();

        if (!$user || $user->guest || !$user->authorise('core.edit', 'com_plugins')) {
            return $fail(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_ACCESS'));
        }

        if (strtoupper($app->getInput()->getMethod()) !== 'POST' || !Session::checkToken('post')) {
            return $fail(Text::_('JINVALID_TOKEN_NOTICE'));
        }

        $input   = $app->getInput()->post;
        $type    = (string) $input->getCmd('type', 'other');
        $type    = \in_array($type, SupportHelper::MESSAGE_TYPES, true) ? $type : 'other';
        $subject = $this->cleanLine((string) $input->getString('subject', ''), 150);
        $message = trim(str_replace("\r\n", "\n", (string) $input->getRaw('message', '')));
        $message = mb_substr(preg_replace('/[^\P{C}\n\t]/u', '', $message) ?? '', 0, 20000);
        $replyTo = trim((string) $input->getString('reply_to', ''));

        if ($subject === '' || $message === '' || !MailHelper::isEmailAddress($replyTo)) {
            return $fail(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_FIELDS'));
        }

        $to = SupportHelper::getSupportEmail($params);

        if ($to === '') {
            return $fail(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_NO_RECIPIENT'));
        }

        // One message a minute per session, so a double click or a stuck
        // key can't flood the support inbox.
        $session = $app->getSession();
        $last    = (int) $session->get('plg_system_csosmembershipplanstyles.support_sent', 0);

        if ($last > 0 && time() - $last < 60) {
            return $fail(Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_WAIT'));
        }

        $name        = $this->cleanLine((string) $user->name, 100);
        $typeLabel   = Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_TYPE_' . strtoupper($type));
        $mailSubject = Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_MAIL_SUBJECT', $typeLabel, $subject);

        $lines = [
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_TYPE_LABEL') . ': ' . $typeLabel,
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_REPLYTO_LABEL') . ': ' . $name . ' <' . $replyTo . '>',
            '',
            $message,
            '',
            '-- ',
            Text::_('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_DETAILS_HEADING'),
        ];

        foreach (SupportHelper::getDetails($params) as $label => $value) {
            $lines[] = $label . ': ' . $value;
        }

        $body = implode("\n", $lines);
        $copy = 'To: ' . $to . "\n" . 'Subject: ' . $mailSubject . "\n\n" . $body;

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->isHtml(false);
            $mailer->addRecipient($to);
            $mailer->addReplyTo($replyTo, $name);
            $mailer->setSubject($mailSubject);
            $mailer->setBody($body);
            $sent = $mailer->Send();
        } catch (\Throwable $e) {
            Log::add('csosmembershipplanstyles: support message not sent: ' . $e->getMessage(), Log::WARNING, 'plg_system_csosmembershipplanstyles');
            $sent = false;
        }

        if ($sent !== true) {
            return $fail(
                Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_ERR_SEND', $to) . ' ' . SupportHelper::getContactSentence($params),
                $copy
            );
        }

        $session->set('plg_system_csosmembershipplanstyles.support_sent', time());

        return ['ok' => true, 'message' => Text::sprintf('PLG_SYSTEM_CSOSMEMBERSHIPPLANSTYLES_SUPPORT_SENT', $to, $replyTo), 'copy' => ''];
    }

    /**
     * One line of plain text: no control characters (so no header breaks),
     * trimmed and cut to $max characters.
     */
    private function cleanLine(string $value, int $max): string
    {
        $value = preg_replace('/\p{C}+/u', ' ', $value) ?? '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, $max);
    }

    /**
     * "Make links bold" (saved as inject_css, on by default).
     */
    private function boldIsOn(): bool
    {
        return (int) $this->params->get('inject_css', 1) === 1;
    }

    /**
     * Read the configured plan IDs as an array of positive integers.
     */
    private function getConfiguredPlanIds(): array
    {
        $raw = $this->params->get('premium_plan_ids', []);

        if (\is_object($raw)) {
            $raw = (array) $raw;
        }

        if (!\is_array($raw)) {
            $raw = $raw === '' || $raw === null ? [] : explode(',', (string) $raw);
        }

        $ids = [];

        foreach ($raw as $value) {
            $id = (int) $value;

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Query OS Membership for active, published subscriber IDs on the given plan IDs.
     */
    private function getMemberIdsForPlans(array $planIds): array
    {
        $db = $this->getDatabase();

        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__osmembership_subscribers'))
            ->whereIn($db->quoteName('plan_id'), $planIds, ParameterType::INTEGER)
            ->where($db->quoteName('plan_subscription_status') . ' = 1')
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('plan_main_record') . ' = 1');

        try {
            $db->setQuery($query);
            $rows = $db->loadColumn() ?: [];
        } catch (\Throwable $e) {
            // OS Membership table likely missing; fail closed without crashing the page.
            return [];
        }

        return array_values(array_unique(array_map('intval', $rows)));
    }

    /**
     * Return the configured CSS class name, sanitised to a safe identifier.
     */
    private function getSanitisedClassName(): string
    {
        $raw = trim((string) $this->params->get('css_class', 'cs-osm-premium-member'));

        // Keep only characters that are valid in a CSS class identifier, and
        // don't let it start with a digit (".1abc" is not a valid selector).
        $clean = preg_replace('/[^A-Za-z0-9_\-]/', '', $raw);

        if ($clean === '' || $clean === null || preg_match('/^(?:\d|-\d|--)/', $clean)) {
            return 'cs-osm-premium-member';
        }

        return $clean;
    }

    /**
     * Add the classes to every `<a href="...view=member&id=N...">` for matching N.
     */
    private function addClassesToMemberLinks(string $body, array $memberIds, array $classes): string
    {
        if ($memberIds === []) {
            return $body;
        }

        $idGroup = implode('|', array_map('intval', $memberIds));
        $pattern = '/<a\b([^>]*?\bhref\s*=\s*"[^"]*\bview=member&(?:amp;)?id=(?:' . $idGroup . ')\b[^"]*"[^>]*)>/i';

        $result = preg_replace_callback(
            $pattern,
            function (array $match) use ($classes): string {
                $attrs = $match[1];

                if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', $attrs)) {
                    $attrs = preg_replace_callback(
                        '/\bclass\s*=\s*"([^"]*)"/i',
                        function (array $cm) use ($classes): string {
                            $existing = trim($cm[1]);
                            $tokens   = $existing === '' ? [] : preg_split('/\s+/', $existing);

                            foreach ($classes as $className) {
                                if (!\in_array($className, $tokens, true)) {
                                    $tokens[] = $className;
                                }
                            }

                            return 'class="' . implode(' ', $tokens) . '"';
                        },
                        $attrs
                    );
                } else {
                    $attrs .= ' class="' . implode(' ', $classes) . '"';
                }

                return '<a' . $attrs . '>';
            },
            $body
        );

        return $result ?? $body;
    }

    /**
     * The Styling tab's options that are set, as one rule for the class,
     * followed by the Custom CSS. Empty options print nothing, so the
     * template's own look stays in charge until an option is set.
     */
    private function buildInlineCss(string $className): string
    {
        $rules = [];

        $color = $this->hexColour('text_color');
        $bg    = $this->hexColour('background_color');

        if ($color !== '') {
            $rules[] = 'color: ' . $color;
        }

        if ($bg !== '') {
            $rules[] = 'background-color: ' . $bg;
        }

        $decoration = (string) $this->params->get('text_decoration', '');

        if (\in_array($decoration, ['underline', 'none'], true)) {
            $rules[] = 'text-decoration: ' . $decoration;
        }

        if ((string) $this->params->get('font_style', '') === 'italic') {
            $rules[] = 'font-style: italic';
        }

        $padding = $this->number('padding', 0, 2);

        if ($padding !== null) {
            $rules[] = 'padding: ' . $padding . 'em';
        }

        $radius = $this->number('border_radius', 0, 50);

        if ($radius !== null) {
            $rules[] = 'border-radius: ' . $radius . 'px';
        }

        $css = $rules === [] ? '' : '.' . $className . ' { ' . implode('; ', $rules) . '; }';

        $custom = trim((string) $this->params->get('custom_css', ''));

        if ($custom !== '') {
            // Every way out of a <style> element starts with "<", so escaping
            // that one character is enough (Joomla-Brain wishlist, Styling +
            // Custom CSS). ">" stays: it is the child combinator.
            $custom = str_replace('<', '\00003c ', $custom);
            $css   .= ($css === '' ? '' : "\n") . $custom;
        }

        return $css;
    }

    /**
     * A colour option as #rgb / #rrggbb (/ with alpha), or '' when unset or not a colour.
     */
    private function hexColour(string $name): string
    {
        $value = trim((string) $this->params->get($name, ''));

        return preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ? $value : '';
    }

    /**
     * A number option within [$min, $max] as a short string, or null when unset or out of range.
     */
    private function number(string $name, float $min, float $max): ?string
    {
        $value = trim((string) $this->params->get($name, ''));

        if ($value === '' || !is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        if ($number < $min || $number > $max) {
            return null;
        }

        return $this->trimNumber($number);
    }

    private function trimNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
    }
}
