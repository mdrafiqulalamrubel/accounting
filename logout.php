<?php
/**
 * logout.php
 */
require_once __DIR__ . '/config/config.php';
Auth::start();
Auth::logout(); // destroys session and redirects to login.php
