<?php if ($this->user->getId() && $this->presence->enabled()): ?>
<li>
    <?php // A filled dot goes online, a hollow one goes offline. ?>
    <?= $this->url->icon($this->presence->hidden() ? 'circle' : 'circle-o', $this->presence->hidden() ? t('Appear online') : t('Appear offline'),
        'PresenceSettingsController', 'toggle', ['plugin' => 'Presence', 'csrf_token' => $this->app->getToken()->getReusableCSRFToken()]) ?>
</li>
<?php endif ?>
