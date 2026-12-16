<?php

return [
  'host' => getenv('DB_HOST') ?: '127.0.0.1',
  'user' => getenv('DB_USER') ?: 'root',
  'pass' => getenv('DB_PASS') ?: '',
  'db' => getenv('DB_NAME') ?: 'pengingat_kuliah',
  'port' => (int)(getenv('DB_PORT') ?: 3306),
  'admin_setup_key' => getenv('ADMIN_SETUP_KEY') ?: '',
  'gemini_key' => getenv('AQ.Ab8RN6Lzu17c3CsfPkPMY3o1b6UP1wkM-KT8GDjq3YUqJrTohw') ?: '',
  'fonnte_token' => getenv('TopJ9H2DaEabk3A6TjfN') ?: '',
  'otp_pepper' => getenv('OTP_PEPPER') ?: '',
];
