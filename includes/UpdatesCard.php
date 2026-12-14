<?php

namespace UpfluentUps;

defined('ABSPATH') || exit;

/**
 * "Get updates" card in the right-hand column of this plugin's own screen,
 * under the offer (PromoCard, which also loads the column's styles). It is a
 * plain link to the sign-up page on upfluent.io: the plugin sends nothing and
 * stores nothing. The link carries UTM parameters naming this plugin, so
 * upfluent.io can count sign-ups per plugin. Administrators only.
 */
class UpdatesCard
{
    const URL    = 'https://upfluent.io/updates/';
    const SOURCE = 'upsell-cross-sell-for-fluentcart';

    /** The sign-up link with this plugin's tracking parameters. */
    public static function url(): string
    {
        return add_query_arg([
            'utm_source'   => self::SOURCE,
            'utm_medium'   => 'plugin',
            'utm_campaign' => 'plugin-updates',
            'utm_content'  => 'admin-card',
        ], self::URL);
    }

    public static function html(): string
    {
        if (!current_user_can('manage_options')) {
            return '';
        }

        return '<section class="upfluent-ups-card upfluent-ups-updates"><div class="upfluent-ups-icon" aria-hidden="true">'
            . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>'
            . '</div>'
            . '<h2>' . esc_html__('New Fluent plugins, in your inbox', 'upsell-cross-sell-for-fluentcart') . '</h2>'
            . '<p>' . esc_html__('We make free plugins for FluentCart, FluentCRM and the rest of the Fluent suite. Get one short email when a new plugin or a big update ships.', 'upsell-cross-sell-for-fluentcart') . '</p>'
            . '<a class="upfluent-ups-btn" href="' . esc_url(self::url()) . '" target="_blank" rel="noopener">' . esc_html__('Get updates', 'upsell-cross-sell-for-fluentcart') . '</a>'
            . '<p class="upfluent-ups-note">' . esc_html__('Opens upfluent.io. Unsubscribe any time.', 'upsell-cross-sell-for-fluentcart') . '</p>'
            . '</section>';
    }
}
