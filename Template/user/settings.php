<div class="page-header"><h2><?= t('Presence') ?></h2></div>

<div data-slot="settings-page" data-layout="split" data-scope="user">
    <form method="post" action="<?= $this->url->href('PresenceSettingsController', 'save', ['plugin' => 'Presence']) ?>" data-settings-form>
        <?= $this->form->csrf() ?>
        <section data-slot="settings-section" id="presence-settings">
            <header><h3><?= t('Presence') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-kind="toggle" data-width="xs">
                    <input type="hidden" name="presence_hidden" value="0">
                    <?= $this->form->label(t('Appear offline'), 'presence_hidden') ?>
                    <p class="form-help" data-part="desc" id="presence-hidden-desc"><?= t('Teammates always see you as offline, and none of your activity is recorded.') ?></p>
                    <div data-part="control">
                        <input type="checkbox" name="presence_hidden" id="form-presence_hidden" value="1"
                               role="switch" data-slot="switch" aria-describedby="presence-hidden-desc" <?= $hidden ? 'checked' : '' ?>>
                        <p data-part="error" id="presence-hidden-error" hidden></p>
                    </div>
                </div>
            </div>
        </section>
        <div class="form-actions" data-slot="save-bar">
            <span data-part="state" role="status"><?= t('All changes saved') ?></span>
            <button type="reset" class="btn" data-action="discard"><?= t('Discard') ?></button>
            <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        </div>
    </form>
</div>
