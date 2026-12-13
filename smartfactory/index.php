<?php
/**
 * SmartFactory MES - Entry Point
 */

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

redirect('auth/login.php');
