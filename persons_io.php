<?php
/**
 * «درون‌ریزی و برون‌بری» اشخاص — یک دکمه در صفحه‌ی اشخاص، دو تب:
 *   persons_io.php?t=import  ← درون‌ریزی از اکسل (inc/screens/persons_import.php)
 *   persons_io.php?t=export  ← برون‌بری به اکسل با فیلتر و فیلتر هوشمند (inc/screens/persons_export.php)
 */
require_once __DIR__ . '/inc/core/functions.php';
require_login();
require INC_DIR . '/screens/' . (($_GET['t'] ?? '') === 'export' ? 'persons_export.php' : 'persons_import.php');
