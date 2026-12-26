# Локальний запуск на macOS

Якщо Homebrew уже встановлений: `brew install php@8.4 node python git`.
За потреби додай PHP до PATH: `export PATH="$(brew --prefix php@8.4)/bin:$PATH"`.
Після розпакування відкрий папку `zone-ai-store` у VS Code. У Terminal виконай:

```bash
cp .env.example .env
php bin/seed.php
php -S 127.0.0.1:8000 -t public router.php
```

Збережи випадкові паролі з термінала, відкрий http://127.0.0.1:8000. Зупинка — Ctrl+C. Для реального AI додай власний ключ і model ID у `.env`, перезапусти сервер. Без ключа доступний offline assistant. Інтерфейс англійський, чат і пошук підтримують українську та англійську.

Для GitHub див. README. Не завантажуй `.env`, приватні JSON-дані чи паролі. GitHub Pages не запускає PHP. Це навчальний MVP, а не готовий до публічної експлуатації магазин.
