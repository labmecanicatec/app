<?php

// check.php shows the resources and the schedules together. The redirect is
// temporary (302) while that page replaces this one
define(constant_name: 'ROOT_DIR', value: '../');

require_once(ROOT_DIR . 'Pages/Pages.php');

header(header: 'Location: ' . Pages::CHECK, replace: true, response_code: 302);
