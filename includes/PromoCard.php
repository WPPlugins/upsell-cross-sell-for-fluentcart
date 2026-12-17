<?php

namespace UpfluentUps;

defined('ABSPATH') || exit;

/**
 * UpFluent's right-hand column on this plugin's own screen: one offer (a new
 * plugin, a deal or a sponsor) above the "Get updates" card. Offers keep the
 * plugin free.
 *
 * The offers ship inside the plugin (includes/offers.php) and one is picked at
 * random each time the screen loads. Nothing is requested from another server
 * and nothing is sent anywhere: the card is plain text and a link, shown to
 * administrators only. New offers arrive with a plugin update.
 */
class PromoCard
{
    const STYLE     = 'upfluent-ups-side';

    /** On the screen whose ?page= is $page, loads the column's styles. */
    public static function register(string $page): void
    {
        add_action('admin_enqueue_scripts', function () use ($page) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which admin screen this is
            if (!isset($_GET['page']) || sanitize_text_field(wp_unslash($_GET['page'])) !== $page) {
                return;
            }
            wp_register_style(self::STYLE, false, [], UPFLUENT_UPS_VERSION);
            wp_enqueue_style(self::STYLE);
            wp_add_inline_style(self::STYLE, self::css());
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

    public static function html(): string
    {
        $promo = current_user_can('manage_options') ? self::pick() : null;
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
            . '<span class="upfluent-ups-label">' . esc_html($label) . '</span>'
            . $head
            . '<h2>' . esc_html($promo['headline']) . '</h2>'
            . ($promo['text'] !== '' ? '<p>' . esc_html($promo['text']) . '</p>' : '')
            . ($style === 'deal' && $promo['end'] ? self::countdown($promo['end']) : '')
            . '<a class="upfluent-ups-btn" href="' . esc_url($promo['url']) . '" target="_blank" rel="noopener">' . esc_html($promo['button']) . '</a>'
            . '<p class="upfluent-ups-note">' . esc_html__('Offers keep this plugin free.', 'upsell-cross-sell-for-fluentcart') . '</p>'
            . '</div>';

        return '<section class="upfluent-ups-card upfluent-ups-promo upfluent-ups-promo--' . esc_attr($style) . '">' . $body . '</section>';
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

    /** The offer to show: one of the bundled offers that is running now, at random. */
    private static function pick()
    {
        $now   = time();
        $ready = [];
        foreach (self::promotions() as $promo) {
            if (($promo['start'] && $now < $promo['start']) || ($promo['end'] && $now >= $promo['end'])) {
                continue;
            }
            $ready[] = $promo;
        }
        return $ready ? $ready[array_rand($ready)] : null;
    }

    /** The offers bundled with the plugin, as plain, bounded text. */
    private static function promotions(): array
    {
        $rows  = include UPFLUENT_UPS_DIR . 'includes/offers.php';
        $clean = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $promo = is_array($row) ? self::clean($row) : null;
            if ($promo) {
                $clean[] = $promo;
            }
        }
        return $clean;
    }

    /** One offer as plain, bounded text; null when it is unusable. */
    private static function clean(array $row)
    {
        $text = function ($key, $max) use ($row) {
            return mb_substr(trim(sanitize_text_field(is_scalar($row[$key] ?? null) ? (string) $row[$key] : '')), 0, $max);
        };
        $url = esc_url_raw(is_string($row['url'] ?? null) ? $row['url'] : '', ['https']);

        $promo = [
            'style'    => in_array($row['style'] ?? '', ['quiet', 'deal', 'sponsor'], true) ? $row['style'] : 'quiet',
            'headline' => $text('headline', 80),
            'text'     => $text('text', 160),
            'button'   => $text('button', 30),
            'url'      => $url,
            'badge'    => $text('badge', 24),
            'sponsor'  => $text('sponsor', 40),
            'start'    => (int) strtotime($text('start', 40)),
            'end'      => (int) strtotime($text('end', 40)),
        ];

        return ($promo['headline'] === '' || $promo['button'] === '' || $url === '') ? null : $promo;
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
            . $c . '-card{box-sizing:border-box;margin:0 0 16px;padding:18px;border:1px solid #e1e4ea;border-radius:12px;background:#fff;'
            . 'box-shadow:0 1px 2px rgba(16,24,40,.06);color:#0e121b;font-size:13px;line-height:1.5}'
            . $c . '-card h2{margin:0 0 6px;padding:0;font-size:15px;font-weight:600;line-height:1.35;color:inherit}'
            . $c . '-card p{margin:0 0 12px;color:#525866}'
            . $c . '-card a' . $c . '-btn,' . $c . '-card a' . $c . '-btn:visited{display:block;padding:9px 14px;border-radius:8px;background:#635bff;color:#fff;font-weight:600;text-align:center;text-decoration:none}'
            . $c . '-card a' . $c . '-btn:hover,' . $c . '-card a' . $c . '-btn:focus{background:#4f46e5;color:#fff}'
            . $c . '-card p' . $c . '-note{margin:8px 0 0;font-size:11px;color:#6b7280;text-align:center}'
            . $c . '-icon{display:flex;align-items:center;justify-content:center;width:38px;height:38px;margin-bottom:10px;border-radius:10px;background:#635bff;color:#fff}'
            . $c . '-updates{border-top:3px solid #635bff}'
            . $c . '-label{display:inline-block;margin-bottom:8px;padding:2px 8px;border-radius:999px;background:rgba(99,91,255,.1);color:#635bff;font-size:11px;font-weight:600;letter-spacing:.02em;text-transform:uppercase}'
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
            . $dark($c . '-card') . '{background:#1a222c;border-color:rgba(255,255,255,.09);color:#f0f3f7}'
            . $dark($c . '-card p') . '{color:#c3c9d3}'
            . $dark($c . '-card p' . $c . '-note') . '{color:#9aa4ae}'
            . $dark($c . '-promo--deal') . '{background:linear-gradient(180deg,#3a2a0c,#1a222c)}'
            . $dark($c . '-promo--deal ' . $c . '-label') . '{background:#4a3410;color:#fcd34d}'
            . $dark($c . '-count span') . '{background:rgba(245,158,11,.2);color:#fde68a}'
            . $dark($c . '-count small') . '{color:#fcd34d}'
            . $dark($c . '-card p' . $c . '-ends') . '{color:#fcd34d}'
            . $dark($c . '-promo--deal a' . $c . '-btn') . '{background:#f59e0b;color:#1d1300}'
            . $dark($c . '-label') . '{background:rgba(99,91,255,.25);color:#c9c5ff}'
            . $dark($c . '-promo--sponsor ' . $c . '-label') . '{background:#2d3744;color:#c3c9d3}';
    }
}
