<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Plugin\Presence\Controller\PresenceSettingsController;
use Kanboard\Plugin\Presence\Model\PresenceSettings;
use Kanboard\Plugin\Presence\Plugin;
use Kanboard\ServiceProvider\ApiProvider;
use KanboardTests\units\Base;

final class SettingsContractTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container->register(new ApiProvider());
        (new Plugin($this->container))->initialize();
    }

    public function testShowRendersTheScopedSettingsContract(): void
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        (new PresenceSettings($this->container))->setHidden(1, true);
        $this->route('PresenceSettingsController', 'show', 'Presence');

        $html = '';
        $response = $this->createMock(Response::class);
        $response->expects($this->once())->method('html')->willReturnCallback(
            static function (string $body) use (&$html): void {
                $html = $body;
            }
        );
        $this->container['response'] = $response;
        (new PresenceSettingsController($this->container))->show();

        $this->assertSettingsContract($html, 'split', '#user-section .sidebar-content', 'user');

        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $form = $document->querySelector('#user-section .sidebar-content form[data-settings-form]');
        $this->assertSame('post', $form->getAttribute('method'));
        $this->assertNotNull($form->querySelector('input[name="csrf_token"]'));
        $state = $form->querySelector('[data-slot="save-bar"] [data-part="state"][role="status"]');
        $this->assertNotNull($state);
        $this->assertSame('All changes saved', trim($state->textContent));
        $discard = $form->querySelector('[data-slot="save-bar"] button[data-action="discard"]');
        $this->assertNotNull($discard);
        $this->assertSame('Discard', trim($discard->textContent));

        $section = $form->querySelector('section[data-slot="settings-section"]');
        $this->assertNotNull($section);
        $heading = $section->querySelector('header h3');
        $this->assertNotNull($heading);
        $this->assertSame('Presence', trim($heading->textContent));
        $row = $section->querySelector('[data-slot="setting"][data-kind="toggle"]');
        $this->assertNotNull($row);
        $fields = $row->querySelectorAll('input[name="presence_hidden"]');
        $this->assertCount(2, $fields);
        $this->assertSame('hidden', $fields->item(0)->getAttribute('type'));
        $this->assertSame('0', $fields->item(0)->getAttribute('value'));
        $switch = $row->querySelector('[data-part="control"] input[type="checkbox"][role="switch"][data-slot="switch"]#form-presence_hidden');
        $this->assertNotNull($switch);
        $this->assertSame($fields->item(1), $switch);
        $this->assertSame('1', $switch->getAttribute('value'));
        $this->assertTrue($switch->hasAttribute('checked'));

        $label = $row->querySelector('label[for="form-presence_hidden"]');
        $this->assertNotNull($label);
        $this->assertSame('Appear offline', trim($label->textContent));
        $description = $row->querySelector('[data-part="desc"].form-help');
        $this->assertSame('Teammates always see you as offline, and none of your activity is recorded.', trim($description->textContent));
        $this->assertNotSame('', $description->id);
        $this->assertSame($description->id, $switch->getAttribute('aria-describedby'));
        $error = $row->querySelector('[data-part="control"] [data-part="error"][hidden]');
        $this->assertNotNull($error);
        $this->assertSame('', trim($error->textContent));
    }

    public function testKitModulesRequestSettingsOnlyForTheSettingsController(): void
    {
        foreach ([
            ['PresenceSettingsController', 'show', 'Presence', ['settings']],
            ['PresenceSettingsController', 'toggle', 'Presence', []],
            ['PresenceSettingsController', 'save', 'Presence', []],
            ['HeartbeatController', 'beat', 'Presence', []],
            ['DashboardController', 'show', null, []],
            ['PresenceSettingsController', 'show', 'OtherPlugin', []],
        ] as [$controller, $action, $plugin, $expected]) {
            $this->route($controller, $action, $plugin);
            $router = $this->container['router'];
            $modules = [];
            $this->container['hook']->merge('kit:modules', $modules, [$router->getController(), $router->getPlugin() ?: null]);
            $this->assertSame($expected, $modules, "$controller::$action ($plugin)");
        }
    }

    private function route(string $controller, string $action, ?string $plugin): void
    {
        $this->container['request'] = new Request(
            $this->container,
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php', 'PHP_SELF' => '/index.php'],
            ['controller' => $controller, 'action' => $action, 'plugin' => $plugin ?? '', 'user_id' => 1]
        );
        $this->container['router']->dispatch();
    }

    private function assertSettingsContract(string $html, string $layout, string $contentSelector, ?string $scope = null): void
    {
        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $content = $document->querySelector($contentSelector);
        $this->assertNotNull($content);
        $pages = $content->querySelectorAll('[data-slot="settings-page"]');
        $this->assertCount(1, $pages);
        $page = $pages->item(0);
        $this->assertContains($layout, ['split', 'indexed']);
        $this->assertSame($layout, $page->getAttribute('data-layout'));
        if ($scope === null) {
            $this->assertFalse($page->hasAttribute('data-scope'));
        } else {
            $this->assertSame($scope, $page->getAttribute('data-scope'));
        }

        $forms = $content->querySelectorAll('form[data-settings-form]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertTrue($page->contains($form));
        $bars = $content->querySelectorAll('[data-slot="save-bar"]');
        $this->assertCount(1, $bars);
        $bar = $bars->item(0);
        $this->assertTrue($form->contains($bar));
        $this->assertTrue($bar->classList->contains('form-actions'));
        $submit = $bar->querySelector('button[type="submit"]');
        $this->assertNotNull($submit);
        $this->assertSame('Save', trim($submit->textContent));

        $settings = $page->querySelectorAll('[data-slot="setting"]');
        $this->assertGreaterThan(0, $settings->length);
        foreach ($settings as $setting) {
            $description = $setting->querySelector('[data-part="desc"].form-help');
            $this->assertNotNull($description);
            $this->assertNotSame('', trim($description->textContent));
            $width = $setting->getAttribute('data-width');
            $widthOptional = in_array($setting->getAttribute('data-kind'), ['toggle', 'action', 'readonly'], true);
            if (!$widthOptional || $setting->hasAttribute('data-width')) {
                $this->assertContains($width, ['xs', 'sm', 'md', 'lg', 'full']);
            }
        }

        foreach ($content->querySelectorAll('label[for]') as $label) {
            $id = $label->getAttribute('for');
            $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
        }
        $this->assertCount(0, $content->querySelectorAll('[style]'));
    }
}
