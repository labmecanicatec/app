<?php

define(constant_name: 'ROOT_DIR', value: '../');

require_once(ROOT_DIR . 'Pages/CheckPage.php');

$page = new CheckPage();
$page->PageLoad();
