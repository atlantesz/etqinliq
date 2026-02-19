# Etkinlik Organizasyon Scripti (Tek Dosya PHP)

Bu proje, **tek bir PHP dosyası** ile etkinlik organizasyonunu uçtan uca yönetmek için hazırlanmıştır.

## Özellikler

- Etkinlik oluşturma ve durum takibi
- Katılımcı yönetimi (bilet tipi ve ödeme durumu dahil)
- Görev/operasyon takibi
- Bütçe & gider yönetimi
- Tedarikçi yönetimi
- SQLite ile otomatik veritabanı oluşturma

## Çalıştırma

```bash
php -S 0.0.0.0:8080 event_manager.php
```

Ardından tarayıcıdan:

```text
http://localhost:8080
```

## Dosyalar

- `event_manager.php`: Tüm uygulama mantığı ve arayüz
- `event_manager.sqlite`: İlk çalıştırmada otomatik oluşan veritabanı dosyası

## Not

Bu yapı sade, taşınabilir ve hızlı kurulum için tek dosya olacak şekilde tasarlandı. İleride istenirse Laravel mimarisine modüler şekilde taşınabilir.
