<?php

// SPDX-License-Identifier: GPL-3.0-or-later

Session::checkLoginUser();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    throw new \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException(['GET']);
}
Html::redirect(plugin_slamanager_web_dir() . '/front/index.php?page=settings');
