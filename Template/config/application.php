<div data-slot="setting" data-kind="toggle" data-width="xs">
    <input type="hidden" name="presence_enabled" value="0">
    <?= $this->form->label(t('Show who is online in projects'), 'presence_enabled') ?>
    <p class="form-help" data-part="desc" id="presence-enabled-desc"><?= t('Shows the avatars of people active in a project in its header.') ?></p>
    <div data-part="control">
        <input type="checkbox" name="presence_enabled" id="form-presence_enabled" value="1"
               role="switch" data-slot="switch" aria-describedby="presence-enabled-desc"
               <?= ($values['presence_enabled'] ?? $this->app->config('presence_enabled', '1')) == 1 ? 'checked' : '' ?>>
    </div>
</div>
