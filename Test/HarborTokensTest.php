<?php
require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Request;
use Kanboard\Plugin\Presence\Plugin;
use Kanboard\ServiceProvider\ApiProvider;
use KanboardTests\units\Base;

class HarborTokensTest extends Base
{
    private const CSS = __DIR__.'/../Assets/css/presence.css';
    private const KIT_TOKENS = ['background', 'foreground', 'muted-foreground', 'success', 'warning'];

    private function css(): string
    {
        return preg_replace('~/\*.*?\*/~s', '', file_get_contents(self::CSS));
    }

    public function testOwnCssHexOnlyAsTokenFallbacks(): void
    {
        $tokens = PLUGINS_DIR.'/Harbor/Assets/css/tokens.css';
        if (is_readable($tokens)) {
            $harborCss = file_get_contents($tokens);
            foreach (self::KIT_TOKENS as $token) {
                $this->assertMatchesRegularExpression('~^\s*--'.$token.'\s*:~m', $harborCss);
            }
        }

        $kitNames = implode('|', self::KIT_TOKENS);
        $outsideKitVars = preg_replace('~var\(\s*--(?:'.$kitNames.')\s*,[^()]*(?:\([^()]*\)[^()]*)*\)~', 'var()', $this->css());
        $this->assertDoesNotMatchRegularExpression('~#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(~i', $outsideKitVars);
    }

    public function testPrivatePaletteAliasesKitTokens(): void
    {
        $css = $this->css();
        $kitNames = implode('|', self::KIT_TOKENS);
        preg_match_all('~(--presence-[\w-]+)\s*:\s*([^;}]*)~', $css, $aliases, PREG_SET_ORDER);
        foreach ($aliases as [, $name, $value]) {
            $this->assertMatchesRegularExpression('~^var\(--(?:'.$kitNames.'),~', $value, $name);
        }

        $this->assertMatchesRegularExpression('~\.presence-plate\s*\{[^}]*--presence-ring:\s*var\(--background, #fff\);~', $css);
        $this->assertMatchesRegularExpression('~\.presence-plate::after\s*\{[^}]*border:[^;}]*var\(--presence-ring(?:,|\))~', $css);
    }

    public function testSitewideStylesheetIsIntentional(): void
    {
        unset($this->container['request']);
        $this->container['request'] = new Request(
            $this->container, ['REQUEST_METHOD' => 'GET'], ['controller' => 'DashboardController', 'action' => 'show'], [], [], []
        );
        $this->container['router']->dispatch();
        $this->container->register(new ApiProvider());
        (new Plugin($this->container))->initialize();

        // Presence dots and their updates are available across the site.
        $hook = $this->container['helper']->hook;
        $this->assertStringContainsString('plugins/Presence/Assets/css/presence.css', $hook->asset('css', 'template:layout:css'));
        $this->assertStringContainsString('plugins/Presence/Assets/js/presence.js', $hook->asset('js', 'template:layout:js'));
        $this->assertLessThanOrEqual(1536, filesize(self::CSS));

        preg_match_all('~([^{}]+)\{~', $this->css(), $rules);
        foreach ($rules[1] as $prelude) {
            if (trim($prelude) === '@media (prefers-reduced-motion: reduce)') {
                continue;
            }
            foreach (explode(',', $prelude) as $selector) {
                $this->assertMatchesRegularExpression(
                    '~^\.(?:presence-strip|presence-bot|presence-plate(?:\[data-(?:presence|self)="[^"]+"\])?(?:::after|\s*>\s*\*)?)$~',
                    trim($selector)
                );
            }
        }
    }
}
