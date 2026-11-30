<?php
// ===== ED Realty Inc. - Settings =====
// These database values are the XAMPP defaults. Change them only if your MySQL differs.
const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'ed_realty';
const DB_USER = 'root';
const DB_PASS = '';

const COMPANY_NAME     = 'ED Realty Inc.';
const COMPANY_PHONE    = '(045) 000-0000';
const COMPANY_EMAIL    = 'example@gmail.com';
const COMPANY_LOCATION = 'Pampanga';
const MARQUEE_TEXT     = 'ED Realty Inc. - Call us at (045) 000-0000 or Email : example@gmail.com - our office is located at Pampanga.';

const APP_TIMEZONE = 'Asia/Manila';
const DB_TIMEZONE  = '+08:00';

// Ticket numbers look like 1000-20261130 (running number from 1000 + the live date).
const TICKET_START = 1000;

const MAX_PHOTO_BYTES = 5242880; // 5 MB

define('APP_ROOT', dirname(__DIR__));
define('PHOTO_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'model houses');
define('PDF_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'inquiries pdf');
