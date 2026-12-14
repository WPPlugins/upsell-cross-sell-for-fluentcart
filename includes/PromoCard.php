<?php

namespace UpfluentUps;

defined('ABSPATH') || exit;

/**
 * UpFluent's right-hand column on this plugin's own screen: one offer (a new
 * plugin, a deal or a sponsor) above the "Get updates" card. Offers keep the
 * plugin free.
 *
 * The list comes from upfluent.io and is asked for only when an administrator
 * opens this screen, at most twice a day; the request carries nothing about
 * the site (no address, no email). Everything shown is plain text and the link
 * can only lead to upfluent.io. An offer can be closed (kept per user); right
 * after, a one-tap question asks why, and the answer (offer id, reason and
 * this plugin's name, nothing else) is sent to upfluent.io. Without
 * JavaScript the close link just hides the offer. define('UPFLUENT_HIDE_OFFERS',
 * true) in wp-config.php turns offers off: no request is made.
 *
 * Feed: GET https://upfluent.io/wp-json/upfluent/v1/promotions
 *   {"promotions": [{"id": "string", "style": "quiet|deal|sponsor",
 *     "plugins": ["plugin-slug", ...] (empty = every plugin),
 *     "headline": "", "text": "", "button": "", "url": "https://upfluent.io/go/...",
 *     "badge": "" (deal), "sponsor": "" (sponsor name),
 *     "start": "2026-12-01T00:00:00Z", "end": "...", "priority": 10}]}
 */
class PromoCard
{
    const FEED      = 'https://upfluent.io/wp-json/upfluent/v1/promotions';
    const FEEDBACK  = 'https://upfluent.io/wp-json/upfluent/v1/promotions/feedback';
    const SLUG      = 'upsell-cross-sell-for-fluentcart';
    const TRANSIENT = 'upfluent_ups_promotions';
    const DISMISSED = 'upfluent_ups_promos_dismissed';
    const ACTION    = 'upfluent_ups_promo';
    const STYLE     = 'upfluent-ups-side';
    const LINK_BASE = 'https://upfluent.io/go/';

    /** Hooks the dismiss/survey handler and, on the screen whose ?page= is $page, the column's styles and script. */
    public static function register(string $page): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
        add_action('admin_enqueue_scripts', function () use ($page) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which admin screen this is
            if (!isset($_GET['page']) || sanitize_text_field(wp_unslash($_GET['page'])) !== $page) {
                return;
            }
            wp_register_style(self::STYLE, false, [], UPFLUENT_UPS_VERSION);
            wp_enqueue_style(self::STYLE);
            wp_add_inline_style(self::STYLE, self::css());
            wp_register_script(self::STYLE, '', [], UPFLUENT_UPS_VERSION, true);
            wp_enqueue_script(self::STYLE);
            wp_add_inline_script(self::STYLE, self::js());
        });
    }

    /** Opens the two-column layout: print the settings after this, then close(). */
    public static function open(): string
    {
        return '<div class="upfluent-ups-layout"><div class="upfluent-ups-main">';
    }

    /** Ends the settings column and prints the right-hand column (empty for non-administrators). */
    public static function close(): string
    {
        $side = self::html() . UpdatesCard::html();
        return '</div>' . ($side === '' ? '' : '<aside class="upfluent-ups-side">' . $side . '</aside>') . '</div>';
    }

    public static function enabled(): bool
    {
        return current_user_can('manage_options') && !(defined('UPFLUENT_HIDE_OFFERS') && UPFLUENT_HIDE_OFFERS === true);
    }

    public static function html(): string
    {
        $promo = self::enabled() ? self::pick() : null;
        if (!$promo) {
            return '';
        }

        $style = $promo['style'];
        $label = __('From UpFluent', 'upsell-cross-sell-for-fluentcart');
        if ($style === 'deal') {
            $label = __('Deal', 'upsell-cross-sell-for-fluentcart');
        } elseif ($style === 'sponsor') {
            $label = __('Sponsored', 'upsell-cross-sell-for-fluentcart');
        }

        $head = '';
        if ($style === 'sponsor' && $promo['sponsor'] !== '') {
            $head = '<div class="upfluent-ups-who"><span class="upfluent-ups-mark" aria-hidden="true">' . esc_html(mb_strtoupper(mb_substr($promo['sponsor'], 0, 1))) . '</span>'
                . '<span class="upfluent-ups-sponsor">' . esc_html($promo['sponsor']) . '</span></div>';
        } elseif ($style === 'deal' && $promo['badge'] !== '') {
            $head = '<div class="upfluent-ups-badge">' . esc_html($promo['badge']) . '</div>';
        }

        $body = '<div class="upfluent-ups-promo-body">'
            . '<a class="upfluent-ups-close" href="' . esc_url(self::actionUrl('dismiss', $promo['id'])) . '" data-upfluent-ups-act="dismiss" aria-label="' . esc_attr__('Hide this offer', 'upsell-cross-sell-for-fluentcart') . '">&times;</a>'
            . '<span class="upfluent-ups-label">' . esc_html($label) . '</span>'
            . $head
            . '<h2>' . esc_html($promo['headline']) . '</h2>'
            . ($promo['text'] !== '' ? '<p>' . esc_html($promo['text']) . '</p>' : '')
            . ($style === 'deal' && $promo['end'] ? self::countdown($promo['end']) : '')
            . '<a class="upfluent-ups-btn" href="' . esc_url($promo['url']) . '" target="_blank" rel="noopener">' . esc_html($promo['button']) . '</a>'
            . '<p class="upfluent-ups-note">' . esc_html__('Offers keep this plugin free.', 'upsell-cross-sell-for-fluentcart') . '</p>'
            . '</div>';

        $survey = '<div class="upfluent-ups-survey" hidden><p class="upfluent-ups-survey-title">' . esc_html__('Thanks. Why hide this one?', 'upsell-cross-sell-for-fluentcart') . '</p>';
        foreach (self::reasons() as $key => $text) {
            $survey .= '<a href="' . esc_url(self::actionUrl('survey', $promo['id'], $key)) . '" data-upfluent-ups-act="survey">' . esc_html($text) . '</a>';
        }
        $survey .= '<button type="button" class="upfluent-ups-skip" data-upfluent-ups-act="skip">' . esc_html__('Skip', 'upsell-cross-sell-for-fluentcart') . '</button></div>';

        return '<section class="upfluent-ups-card upfluent-ups-promo upfluent-ups-promo--' . esc_attr($style) . '" data-promo="' . esc_attr($promo['id']) . '">' . $body . $survey . '</section>';
    }

    /** The close and survey links: admin-post with a nonce, so they also work without JavaScript. */
    private static function actionUrl(string $go, string $id, string $reason = ''): string
    {
        $args = ['action' => self::ACTION, 'go' => $go, 'promo' => $id];
        if ($reason !== '') {
            $args['reason'] = $reason;
        }
        return wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), self::ACTION);
    }

    /** @return array<string,string> reason key => text */
    private static function reasons(): array
    {
        return [
            'not-relevant' => __('Not relevant to me', 'upsell-cross-sell-for-fluentcart'),
            'have-it'      => __('I already have it', 'upsell-cross-sell-for-fluentcart'),
            'too-many'     => __('Too many offers', 'upsell-cross-sell-for-fluentcart'),
        ];
    }

    /** Close (remember it for this user) or answer the survey (tell upfluent.io why). */
    public static function handle(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'upsell-cross-sell-for-fluentcart'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $go     = isset($_GET['go']) ? sanitize_key(wp_unslash($_GET['go'])) : '';
        $id     = isset($_GET['promo']) ? self::id(sanitize_text_field(wp_unslash($_GET['promo']))) : '';
        $reason = isset($_GET['reason']) ? sanitize_key(wp_unslash($_GET['reason'])) : '';

        if ($go === 'dismiss') {
            self::dismiss($id);
        } elseif ($go === 'survey' && $id !== '' && isset(self::reasons()[$reason])) {
            self::sendReason($id, $reason);
        }

        if (!empty($_GET['ajax'])) {
            nocache_headers();
            status_header(204);
            exit;
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    /** Remembers, for this user, that an offer was closed. */
    public static function dismiss(string $id): void
    {
        $id = self::id($id);
        if ($id === '') {
            return;
        }
        $dismissed   = self::dismissed();
        $dismissed[] = $id;
        update_user_meta(get_current_user_id(), self::DISMISSED, array_slice(array_values(array_unique($dismissed)), -50));
    }

    /** Tells upfluent.io why an offer was closed: the offer, the reason and this plugin. Nothing about the site. */
    private static function sendReason(string $id, string $reason): void
    {
        wp_safe_remote_post(self::FEEDBACK, [
            'timeout'    => 3,
            'redirection' => 0,
            'limit_response_size' => 65536,
            'blocking'   => false,
            'user-agent' => 'UpFluent-Plugin/' . UPFLUENT_UPS_VERSION,
            'headers'    => ['Content-Type' => 'application/json'],
            'body'       => wp_json_encode(['promo' => $id, 'reason' => $reason, 'plugin' => self::SLUG]),
        ]);
    }

    /** "Ends in" tiles for a deal, worked out when the screen loads. */
    private static function countdown(int $end): string
    {
        $left = $end - time();
        if ($left <= 0) {
            return '';
        }
        $days    = (int) floor($left / DAY_IN_SECONDS);
        $hours   = (int) floor(($left % DAY_IN_SECONDS) / HOUR_IN_SECONDS);
        $minutes = (int) floor(($left % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS);

        $tiles = '';
        if ($days > 0) {
            $tiles .= '<span>' . $days . '<small>' . esc_html__('days', 'upsell-cross-sell-for-fluentcart') . '</small></span>';
        }
        $tiles .= '<span>' . $hours . '<small>' . esc_html__('hours', 'upsell-cross-sell-for-fluentcart') . '</small></span>'
            . '<span>' . $minutes . '<small>' . esc_html__('min', 'upsell-cross-sell-for-fluentcart') . '</small></span>';

        return '<p class="upfluent-ups-ends">' . esc_html__('Ends in', 'upsell-cross-sell-for-fluentcart') . '</p><div class="upfluent-ups-count">' . $tiles . '</div>';
    }

    /** The offer to show: for this plugin, running now, not closed, highest priority. */
    private static function pick()
    {
        $now       = time();
        $dismissed = self::dismissed();
        $best      = null;
        foreach (self::promotions() as $promo) {
            if (in_array($promo['id'], $dismissed, true)) {
                continue;
            }
            if ($promo['plugins'] && !in_array(self::SLUG, $promo['plugins'], true)) {
                continue;
            }
            if (($promo['start'] && $now < $promo['start']) || ($promo['end'] && $now >= $promo['end'])) {
                continue;
            }
            if (!$best || $promo['priority'] > $best['priority']) {
                $best = $promo;
            }
        }
        return $best;
    }

    /** @return string[] */
    private static function dismissed(): array
    {
        $stored = get_user_meta(get_current_user_id(), self::DISMISSED, true);
        return is_array($stored) ? array_map('strval', $stored) : [];
    }

    /** The cleaned list, from the cache or upfluent.io. A failed request is not retried for 6 hours. */
    private static function promotions(): array
    {
        $cached = get_transient(self::TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }

        $response = wp_safe_remote_get(self::FEED, [
            'timeout'    => 3,
            // WordPress's default user agent names the site; this one does not.
            'user-agent' => 'UpFluent-Plugin/' . UPFLUENT_UPS_VERSION,
            'headers'    => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_transient(self::TRANSIENT, [], 6 * HOUR_IN_SECONDS);
            return [];
        }

        $body  = json_decode((string) wp_remote_retrieve_body($response), true);
        $clean = [];
        foreach (is_array($body) && isset($body['promotions']) && is_array($body['promotions']) ? $body['promotions'] : [] as $row) {
            $promo = is_array($row) ? self::clean($row) : null;
            if ($promo) {
                $clean[] = $promo;
            }
            if (count($clean) >= 20) {
                break;
            }
        }
        set_transient(self::TRANSIENT, $clean, 12 * HOUR_IN_SECONDS);
        return $clean;
    }

    /** One feed row as plain, bounded text; null when it is unusable. */
    private static function clean(array $row)
    {
        $text = function ($key, $max) use ($row) {
            return mb_substr(trim(sanitize_text_field(is_scalar($row[$key] ?? null) ? (string) $row[$key] : '')), 0, $max);
        };
        $url = esc_url_raw(is_string($row['url'] ?? null) ? $row['url'] : '', ['https']);

        $promo = [
            'id'       => self::id($text('id', 64)),
            'style'    => in_array($row['style'] ?? '', ['quiet', 'deal', 'sponsor'], true) ? $row['style'] : 'quiet',
            'plugins'  => array_values(array_filter(array_map('sanitize_key', is_array($row['plugins'] ?? null) ? $row['plugins'] : []))),
            'headline' => $text('headline', 80),
            'text'     => $text('text', 160),
            'button'   => $text('button', 30),
            'url'      => $url,
            'badge'    => $text('badge', 24),
            'sponsor'  => $text('sponsor', 40),
            'start'    => (int) strtotime($text('start', 40)),
            'end'      => (int) strtotime($text('end', 40)),
            'priority' => (int) ($row['priority'] ?? 0),
        ];

        if ($promo['id'] === '' || $promo['headline'] === '' || $promo['button'] === '' || strpos($url, self::LINK_BASE) !== 0) {
            return null;
        }
        return $promo;
    }

    private static function id(string $id): string
    {
        return substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $id), 0, 64);
    }

    /** Close and survey without a page load: the links stay as the no-JavaScript fallback. */
    private static function js(): string
    {
        return "document.addEventListener('click',function(e){"
            . "var t=e.target.closest('[data-upfluent-ups-act]');if(!t){return;}"
            . "var card=t.closest('.upfluent-ups-promo');if(!card){return;}"
            . "var act=t.getAttribute('data-upfluent-ups-act');"
            . "if(act==='skip'){card.remove();return;}"
            . "e.preventDefault();"
            . "fetch(t.href+'&ajax=1',{credentials:'same-origin'}).catch(function(){});"
            . "var s=card.querySelector('.upfluent-ups-survey'),b=card.querySelector('.upfluent-ups-promo-body');"
            . "if(act==='dismiss'&&s&&b){b.hidden=true;s.hidden=false;}else{card.remove();}"
            . "});";
    }

    private static function css(): string
    {
        $c    = '.upfluent-ups';
        $dark = static function (string $rule) {
            $out = [];
            foreach (['body.fluent_theme_dark', 'html.fluent_theme_dark', 'html.dark'] as $scope) {
                $out[] = $scope . ' ' . $rule;
            }
            return implode(',', $out);
        };

        return $c . '-layout{display:flex;align-items:flex-start;gap:24px;max-width:1500px}'
            . $c . '-main{flex:1 1 auto;min-width:0}'
            . $c . '-side{flex:0 0 300px;position:sticky;top:52px;margin:16px 20px 40px 0}'
            . '@media (max-width:1100px){' . $c . '-layout{display:block}' . $c . '-side{position:static;max-width:960px;margin:0 20px 24px 0}}'
            . $c . '-card{position:relative;box-sizing:border-box;margin:0 0 16px;padding:18px;border:1px solid #e1e4ea;border-radius:12px;background:#fff;'
            . 'box-shadow:0 1px 2px rgba(16,24,40,.06);color:#0e121b;font-size:13px;line-height:1.5}'
            . $c . '-card h2{margin:0 0 6px;padding:0;font-size:15px;font-weight:600;line-height:1.35;color:inherit}'
            . $c . '-card p{margin:0 0 12px;color:#525866}'
            . $c . '-card [hidden]{display:none!important}'
            . $c . '-card a' . $c . '-btn,' . $c . '-card a' . $c . '-btn:visited{display:block;padding:9px 14px;border-radius:8px;background:#635bff;color:#fff;font-weight:600;text-align:center;text-decoration:none}'
            . $c . '-card a' . $c . '-btn:hover,' . $c . '-card a' . $c . '-btn:focus{background:#4f46e5;color:#fff}'
            . $c . '-card p' . $c . '-note{margin:8px 0 0;font-size:11px;color:#6b7280;text-align:center}'
            . $c . '-icon{display:flex;align-items:center;justify-content:center;width:38px;height:38px;margin-bottom:10px;border-radius:10px;background:#635bff;color:#fff}'
            . $c . '-updates{border-top:3px solid #635bff}'
            . $c . '-label{display:inline-block;margin-bottom:8px;padding:2px 8px;border-radius:999px;background:rgba(99,91,255,.1);color:#635bff;font-size:11px;font-weight:600;letter-spacing:.02em;text-transform:uppercase}'
            . $c . '-close,' . $c . '-close:visited{position:absolute;top:6px;right:8px;padding:2px 8px;border-radius:6px;color:#6b7280;font-size:20px;line-height:1;text-decoration:none}'
            . $c . '-close:hover,' . $c . '-close:focus{background:rgba(100,116,139,.15);color:#0e121b}'
            . $c . '-promo--quiet{border-left:4px solid #635bff}'
            . $c . '-promo--deal{border-color:#f59e0b;background:linear-gradient(180deg,#fff7e6,#fff)}'
            . $c . '-promo--deal ' . $c . '-label{background:#fff1cf;color:#7a5200}'
            . $c . '-badge{display:inline-block;margin:0 0 10px;padding:8px 10px;border-radius:8px;background:#f59e0b;color:#1d1300;font-size:22px;font-weight:800;line-height:1;letter-spacing:-.02em}'
            . $c . '-promo--deal a' . $c . '-btn,' . $c . '-promo--deal a' . $c . '-btn:visited{background:#1d2327}'
            . $c . '-promo--deal a' . $c . '-btn:hover,' . $c . '-promo--deal a' . $c . '-btn:focus{background:#000}'
            . $c . '-card p' . $c . '-ends{margin:0 0 4px;font-size:11px;color:#7a5200;font-weight:600;text-transform:uppercase;letter-spacing:.02em}'
            . $c . '-count{display:flex;gap:6px;margin:0 0 12px}'
            . $c . '-count span{flex:1;padding:6px 0;border-radius:8px;background:rgba(245,158,11,.15);color:#1d1300;font-size:16px;font-weight:700;text-align:center;font-variant-numeric:tabular-nums}'
            . $c . '-count small{display:block;font-size:11px;font-weight:500;color:#7a5200}'
            . $c . '-promo--sponsor{border-top:4px solid #475569}'
            . $c . '-promo--sponsor ' . $c . '-label{background:#eef0f3;color:#525866}'
            . $c . '-who{display:flex;align-items:center;gap:10px;margin:0 0 10px}'
            . $c . '-mark{display:flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:9px;background:#475569;color:#fff;font-size:16px;font-weight:800}'
            . $c . '-sponsor{font-size:14px;font-weight:600}'
            . $c . '-promo--sponsor a' . $c . '-btn,' . $c . '-promo--sponsor a' . $c . '-btn:visited{background:#475569}'
            . $c . '-promo--sponsor a' . $c . '-btn:hover,' . $c . '-promo--sponsor a' . $c . '-btn:focus{background:#334155}'
            . $c . '-card p' . $c . '-survey-title{margin:0 0 10px;font-size:14px;font-weight:600;color:inherit}'
            . $c . '-survey a,' . $c . '-survey a:visited{display:block;margin:0 0 6px;padding:9px 10px;border:1px solid #e1e4ea;border-radius:8px;color:inherit;text-decoration:none}'
            . $c . '-survey a:hover,' . $c . '-survey a:focus{border-color:#635bff;color:inherit}'
            . $c . '-skip{display:block;width:100%;padding:6px;border:0;background:none;color:#6b7280;font-size:12px;cursor:pointer}'
            . $dark($c . '-card') . '{background:#1a222c;border-color:rgba(255,255,255,.09);color:#f0f3f7}'
            . $dark($c . '-card p') . '{color:#c3c9d3}'
            . $dark($c . '-card p' . $c . '-note') . '{color:#9aa4ae}'
            . $dark($c . '-promo--deal') . '{background:linear-gradient(180deg,#3a2a0c,#1a222c)}'
            . $dark($c . '-promo--deal ' . $c . '-label') . '{background:#4a3410;color:#fcd34d}'
            . $dark($c . '-count span') . '{background:rgba(245,158,11,.2);color:#fde68a}'
            . $dark($c . '-count small') . '{color:#fcd34d}'
            . $dark($c . '-card p' . $c . '-ends') . '{color:#fcd34d}'
            . $dark($c . '-promo--deal a' . $c . '-btn') . '{background:#f59e0b;color:#1d1300}'
            . $dark($c . '-survey a') . '{border-color:rgba(255,255,255,.14)}'
            . $dark($c . '-label') . '{background:rgba(99,91,255,.25);color:#c9c5ff}'
            . $dark($c . '-promo--sponsor ' . $c . '-label') . '{background:#2d3744;color:#c3c9d3}'
            . $dark($c . '-close') . '{color:#9aa4ae}';
    }
}
