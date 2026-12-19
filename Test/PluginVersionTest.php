<?php
require_once 'tests/units/Base.php';

use KanboardTests\units\Base;
use Kanboard\Plugin\Presence\Plugin;

// Tag == plugin.json == getPluginVersion(): drift across the three is the most common release defect.
class PluginVersionTest extends Base
{
    public function testVersionIsAligned(): void
    {
        $json = json_decode(file_get_contents(__DIR__.'/../plugin.json'), true);
        $this->assertSame('1.4.0', $json['version']);
        $this->assertSame($json['version'], (new Plugin($this->container))->getPluginVersion());
    }

    // ModMenu's normalizeDeps reads {plugin, min_version, reason} with a BARE version;
    // any other shape (e.g. {name, version: ">=x"}) is silently dropped.
    public function testRecommendsUsesModMenuDependencyShape(): void
    {
        $json = json_decode(file_get_contents(__DIR__.'/../plugin.json'), true);
        $this->assertSame([], $json['requires']);
        $this->assertSame(['Agents', 'Harbor', 'McpServer'], array_column($json['recommends'], 'plugin'));
        $this->assertSame(['0.3.2', '2.3.0', '0.7.0'], array_column($json['recommends'], 'min_version'));
        foreach ($json['recommends'] as $dependency) {
            $this->assertNotSame('', $dependency['reason'] ?? '');
            $this->assertArrayNotHasKey('name', $dependency);
            $this->assertArrayNotHasKey('version', $dependency);
        }
    }
}
