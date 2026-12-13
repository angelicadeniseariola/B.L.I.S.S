<?php
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b2e49">
  <title><?= e($title . ' - B.L.I.S.S.') ?></title>
  <link rel="icon" type="image/png" href="assets/image/logo.png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <link href="assets/css/auth.css" rel="stylesheet">
</head>

<body class="auth-body">
  <div class="auth-card">
    <aside class="auth-left">
      <img class="auth-logo" src="assets/image/logo.png" alt="Bubbles Laundry Services logo">
      <h2>B.L.I.S.S.</h2>
      <div class="tag">Bubbles Laundry Information and Service System</div>
      <ul class="auth-feats">
        <li><span class="ck"><i class="bi bi-check-lg"></i></span>Track your laundry in real time</li>
        <li><span class="ck"><i class="bi bi-check-lg"></i></span>See your orders, balance and spending</li>
        <li><span class="ck"><i class="bi bi-check-lg"></i></span>Book pick-up or delivery online</li>
      </ul>
      <div class="foot">PHP &middot; PostgreSQL &middot; Poblacion II, Sto. Tomas City, Batangas</div>
    </aside>

    <section class="auth-right">
      <h1><?= e($heading) ?></h1>
      <div class="sub"><?= e($sub) ?></div>