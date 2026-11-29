<?php
require_once 'tests/units/Base.php';
use KanboardTests\units\Base;

class AssetsTest extends Base
{
    public function testCssStylesAllThreeStatesAndReducedMotion(): void
    {
        $css = file_get_contents(__DIR__.'/../Assets/css/presence.css');
        foreach (['online' => 'var(--success, #2fb344)', 'away' => 'var(--warning, #f2a01b)', 'offline' => 'var(--muted-foreground, #9aa0a6)'] as $state => $color) {
            $selector = '.presence-plate[data-presence="'.$state.'"]::after';
            $this->assertMatchesRegularExpression('~'.preg_quote($selector, '~').'\s*\{[^}]*background:\s*'.preg_quote($color, '~').'\s*;~', $css);
        }
        $this->assertMatchesRegularExpression('~\.presence-bot\s*\{[^}]*background:\s*var\(--foreground, #333\);[^}]*color:\s*var\(--background, #fff\);~', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function testPlateNotTheInnerAvatarOwnsTheHoverTitle(): void
    {
        $this->assertStringContainsString('.presence-plate > * { pointer-events: none; }', file_get_contents(__DIR__.'/../Assets/css/presence.css'));
    }

    public function testJsDispatchesContractEvent(): void
    {
        $this->assertStringContainsString("'presence:update'", file_get_contents(__DIR__.'/../Assets/js/presence.js'));
    }
}
