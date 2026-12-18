<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Access;
use GlpiPlugin\Slamanager\ProfileTab;

Session::checkLoginUser();
if (!Plugin::isPluginActive('slamanager')) {
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}
try {
    Access::post();
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    ProfileTab::save(
        (int) $id,
        is_array($_POST['rights'] ?? null) ? $_POST['rights'] : [],
    );
} catch (\DomainException $e) {
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}
Html::redirect(Profile::getFormURLWithID((int) $id));
