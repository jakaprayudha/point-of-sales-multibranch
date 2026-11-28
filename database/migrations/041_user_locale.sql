-- Bahasa tampilan per pengguna (id = Bahasa Indonesia, en = English).
ALTER TABLE users ADD COLUMN locale VARCHAR(5) NOT NULL DEFAULT 'id' AFTER wa_phone;
