<?php
/** @var string $pageTitle */
/** @var string|null $pageDescription */
$pageTitle = $pageTitle ?? 'Aana Network';
$pageDescription = $pageDescription ?? 'Where your success begins.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#2563eb">
<title><?= htmlspecialchars($pageTitle) ?> — Aana Network</title>
<meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
<link rel="icon" type="image/png" href="/logo.png">
<link rel="manifest" href="/manifest.json">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui'] },
        colors: {
          brand: {
            DEFAULT: '#2563eb',
            light: '#3b82f6',
            dark: '#1d4ed8',
            purple: '#7c3aed',
            bg: '#eff6ff',
          },
        },
        backgroundImage: {
          'brand-gradient': 'linear-gradient(135deg, #2563eb, #7c3aed)',
        },
      },
    },
  };
</script>
<style>
  :root { --brand: #2563eb; --brand-purple: #7c3aed; }
  body { font-family: 'Inter', ui-sans-serif, system-ui; }
  .btn-brand {
    background: linear-gradient(135deg, #2563eb, #7c3aed);
    color: #fff; border-radius: 9999px; padding: 12px 28px;
    font-weight: 600; display: inline-flex; align-items: center; gap: 8px;
    transition: transform 0.15s, box-shadow 0.15s;
    box-shadow: 0 4px 16px rgba(37,99,235,0.25);
  }
  .btn-brand:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(37,99,235,0.35); }
  .btn-brand:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
  .field-label { @apply block text-sm font-medium text-gray-700 mb-1.5; }
  .field-input {
    width: 100%; padding: 10px 14px; border: 1px solid #e5e7eb;
    border-radius: 8px; font-size: 0.95rem; background: #fff;
    transition: border-color 0.15s, box-shadow 0.15s;
  }
  .field-input:focus {
    outline: none; border-color: var(--brand);
    box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
  }
  /* WhatsApp-style circular send button (used by feed + DM compose) */
  .send-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 44px; height: 44px;
    border-radius: 9999px;
    background: linear-gradient(135deg, #2563eb, #7c3aed);
    color: #fff; border: 0; cursor: pointer;
    box-shadow: 0 2px 10px rgba(37, 99, 235, 0.35);
    transition: transform 0.15s ease, box-shadow 0.15s ease, opacity 0.15s ease;
  }
  .send-btn:hover  { transform: translateY(-1px); box-shadow: 0 4px 16px rgba(37, 99, 235, 0.45); }
  .send-btn:active { transform: translateY(0); }
  .send-btn.is-disabled,
  .send-btn:disabled {
    opacity: 0.4; cursor: not-allowed;
    transform: none; box-shadow: none;
  }
  .send-btn svg { transform: translateX(-1px); }
</style>
<script src="/assets/app.js"></script>
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-white text-gray-900 antialiased min-h-screen flex flex-col">
