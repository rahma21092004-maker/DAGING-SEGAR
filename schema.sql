-- Skema database Toko Daging Segar (MySQL 5.7+ / MariaDB 10.3+)
-- Cara pakai: phpMyAdmin -> pilih database -> tab Import -> pilih file ini.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS toko (
  id          VARCHAR(40)  NOT NULL,
  name        VARCHAR(70)  NOT NULL,
  category    VARCHAR(40)  NOT NULL DEFAULT '',
  emoji       VARCHAR(16)  NOT NULL DEFAULT '',
  description VARCHAR(180) NOT NULL DEFAULT '',
  zone        VARCHAR(65)  NOT NULL DEFAULT '',
  whatsapp    VARCHAR(20)  NOT NULL DEFAULT '',
  accent      VARCHAR(16)  NOT NULL DEFAULT '',
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  qris_file   VARCHAR(80)  NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS produk (
  id          VARCHAR(60)  NOT NULL,
  store_id    VARCHAR(40)  NOT NULL,
  name        VARCHAR(80)  NOT NULL,
  price       INT UNSIGNED NOT NULL,
  unit        VARCHAR(20)  NOT NULL,
  emoji       VARCHAR(16)  NOT NULL DEFAULT '',
  stock       INT UNSIGNED NOT NULL DEFAULT 0,
  description VARCHAR(300) NOT NULL DEFAULT '',
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_produk_toko (store_id),
  CONSTRAINT fk_produk_toko FOREIGN KEY (store_id) REFERENCES toko(id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan (
  id               VARCHAR(16)  NOT NULL,
  store_id         VARCHAR(40)  NOT NULL,
  buyer_name       VARCHAR(80)  NOT NULL,
  buyer_phone      VARCHAR(20)  NOT NULL,
  buyer_phone_norm VARCHAR(20)  NOT NULL,
  buyer_address    VARCHAR(300) NOT NULL DEFAULT '',
  fulfillment      VARCHAR(10)  NOT NULL,
  notes            VARCHAR(300) NOT NULL DEFAULT '',
  method           VARCHAR(10)  NOT NULL,
  subtotal         INT UNSIGNED NOT NULL,
  shipping_fee     INT UNSIGNED NULL,
  shipping_status  VARCHAR(30)  NOT NULL,
  discount_pct     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  discount         INT UNSIGNED NOT NULL DEFAULT 0,
  total            INT UNSIGNED NOT NULL,
  status           VARCHAR(40)  NOT NULL,
  payment_status   VARCHAR(30)  NOT NULL,
  stock_deducted   TINYINT(1)   NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pesanan_toko (store_id, created_at),
  KEY idx_pesanan_bayar (payment_status),
  CONSTRAINT fk_pesanan_toko FOREIGN KEY (store_id) REFERENCES toko(id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan_item (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id   VARCHAR(16)  NOT NULL,
  product_id VARCHAR(60)  NOT NULL,
  name       VARCHAR(80)  NOT NULL,
  unit       VARCHAR(20)  NOT NULL,
  price      INT UNSIGNED NOT NULL,
  qty        INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_item_pesanan (order_id),
  CONSTRAINT fk_item_pesanan FOREIGN KEY (order_id) REFERENCES pesanan(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS akun (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','merchant') NOT NULL,
  store_id      VARCHAR(40)  NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_akun_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sesi (
  token_hash CHAR(64)     NOT NULL,
  akun_id    INT UNSIGNED NOT NULL,
  expires_at DATETIME     NOT NULL,
  PRIMARY KEY (token_hash),
  KEY idx_sesi_exp (expires_at),
  CONSTRAINT fk_sesi_akun FOREIGN KEY (akun_id) REFERENCES akun(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pembatas percobaan (login salah, pesanan beruntun)
CREATE TABLE IF NOT EXISTS batas (
  k        VARCHAR(80)  NOT NULL,
  n        INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at DATETIME     NOT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;

-- ===== Data awal =====

INSERT IGNORE INTO toko (id,name,category,emoji,description,zone,whatsapp,accent,active) VALUES ('daging','Toko Daging Segar','Protein Segar','🥩','Daging sapi, kambing, ayam, bebek, dan jeroan segar setiap hari','Blok B-02','089516038380','#ca7367',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-1','daging','Daging Sapi Has Dalam',140000,'kg','🥩',20,'Daging sapi segar potongan has dalam.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-2','daging','Daging Sapi Has Luar',125000,'kg','🥩',20,'Daging sapi segar potongan has luar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-3','daging','Daging Sapi Sandung Lamur',110000,'kg','🥩',20,'Daging sapi segar potongan sandung lamur.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-4','daging','Daging Sapi Sengkel',95000,'kg','🥩',20,'Daging sapi segar potongan sengkel.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-5','daging','Daging Sapi Giling',120000,'kg','🍖',20,'Daging sapi giling segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-6','daging','Daging Sapi Tetelan',70000,'kg','🥩',20,'Daging sapi tetelan segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-7','daging','Iga Sapi',110000,'kg','🍖',20,'Iga sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-8','daging','Buntut Sapi',95000,'kg','🍖',20,'Buntut sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-9','daging','Tulang Sapi',45000,'kg','🦴',20,'Tulang sapi segar untuk kaldu.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-10','daging','Hati Sapi',90000,'kg','🥩',20,'Hati sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-11','daging','Paru Sapi',75000,'kg','🥩',20,'Paru sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-12','daging','Babat Sapi',70000,'kg','🥩',20,'Babat sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-13','daging','Lidah Sapi',100000,'kg','🥩',20,'Lidah sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-14','daging','Limpa Sapi',70000,'kg','🥩',20,'Limpa sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-15','daging','Jantung Sapi',75000,'kg','🥩',20,'Jantung sapi segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-16','daging','Daging Kambing',135000,'kg','🥩',20,'Daging kambing segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-17','daging','Iga Kambing',125000,'kg','🍖',20,'Iga kambing segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-18','daging','Hati Kambing',85000,'kg','🥩',20,'Hati kambing segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-19','daging','Ayam Broiler Utuh',36000,'kg','🍗',20,'Ayam broiler utuh segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-20','daging','Ayam Kampung Utuh',75000,'kg','🍗',20,'Ayam kampung utuh segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-21','daging','Dada Ayam',38000,'kg','🍗',20,'Dada ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-22','daging','Paha Ayam Atas',36000,'kg','🍗',20,'Paha atas ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-23','daging','Paha Ayam Bawah',34000,'kg','🍗',20,'Paha bawah ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-24','daging','Sayap Ayam',32000,'kg','🍗',20,'Sayap ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-25','daging','Ceker Ayam',22000,'kg','🍗',20,'Ceker ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-26','daging','Hati Ayam',28000,'kg','🍗',20,'Hati ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-27','daging','Ampela Ayam',30000,'kg','🍗',20,'Ampela ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-28','daging','Usus Ayam',20000,'kg','🍗',20,'Usus ayam segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-29','daging','Daging Bebek',70000,'kg','🦆',20,'Daging bebek segar.',1);
INSERT IGNORE INTO produk (id,store_id,name,price,unit,emoji,stock,description,active) VALUES ('daging-30','daging','Daging Ayam Fillet',48000,'kg','🍗',20,'Daging ayam fillet tanpa tulang.',1);
