-- ITAFLIX - esquema do banco (MySQL 5.7+/MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  slug VARCHAR(60) NOT NULL UNIQUE,
  level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  period_days INT UNSIGNED NOT NULL DEFAULT 30,
  description VARCHAR(255) NOT NULL DEFAULT '',
  features TEXT NULL,
  highlight TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','moderator','editor','admin','superadmin') NOT NULL DEFAULT 'user',
  status ENUM('active','banned','pending') NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  verify_token VARCHAR(64) NULL,
  plan_id INT UNSIGNED NULL,
  plan_expires_at DATETIME NULL,
  last_login_at DATETIME NULL,
  last_ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_users_role (role),
  INDEX idx_users_status (status),
  INDEX idx_users_created (created_at),
  CONSTRAINT fk_users_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS remember_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  selector CHAR(24) NOT NULL UNIQUE,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  CONSTRAINT fk_rem_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(40) NOT NULL,
  avatar VARCHAR(10) NOT NULL DEFAULT 'a1',
  is_kids TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_profiles_user (user_id),
  CONSTRAINT fk_prof_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  slug VARCHAR(70) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  show_on_home TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- kind = movie | series. Séries usam seasons/episodes; filmes usam source_* diretamente.
CREATE TABLE IF NOT EXISTS videos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('movie','series') NOT NULL DEFAULT 'movie',
  title VARCHAR(160) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  synopsis TEXT NULL,
  year SMALLINT UNSIGNED NULL,
  duration_min SMALLINT UNSIGNED NULL,
  age_rating ENUM('L','10','12','14','16','18') NOT NULL DEFAULT 'L',
  cast_list VARCHAR(500) NOT NULL DEFAULT '',
  director VARCHAR(120) NOT NULL DEFAULT '',
  tags VARCHAR(255) NOT NULL DEFAULT '',
  poster VARCHAR(190) NULL,
  backdrop VARCHAR(190) NULL,
  trailer_url VARCHAR(500) NULL,
  source_type ENUM('file','external','embed') NOT NULL DEFAULT 'external',
  source_value VARCHAR(600) NULL,
  intro_start SMALLINT UNSIGNED NULL,
  intro_end SMALLINT UNSIGNED NULL,
  status ENUM('draft','published','scheduled') NOT NULL DEFAULT 'draft',
  publish_at DATETIME NULL,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  min_plan TINYINT UNSIGNED NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_videos_status (status, publish_at),
  INDEX idx_videos_kind (kind),
  INDEX idx_videos_featured (featured),
  INDEX idx_videos_views (views),
  INDEX idx_videos_year (year),
  INDEX idx_videos_created (created_at),
  FULLTEXT KEY ft_videos (title, synopsis, cast_list, tags)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS video_categories (
  video_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (video_id, category_id),
  INDEX idx_vc_cat (category_id),
  CONSTRAINT fk_vc_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE,
  CONSTRAINT fk_vc_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS seasons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  video_id INT UNSIGNED NOT NULL,
  number SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  title VARCHAR(120) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_seasons_video (video_id, number),
  CONSTRAINT fk_seasons_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS episodes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  season_id INT UNSIGNED NOT NULL,
  video_id INT UNSIGNED NOT NULL,
  number SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  title VARCHAR(160) NOT NULL,
  synopsis TEXT NULL,
  duration_min SMALLINT UNSIGNED NULL,
  thumb VARCHAR(190) NULL,
  source_type ENUM('file','external','embed') NOT NULL DEFAULT 'external',
  source_value VARCHAR(600) NULL,
  intro_start SMALLINT UNSIGNED NULL,
  intro_end SMALLINT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ep_season (season_id, sort_order),
  INDEX idx_ep_video (video_id),
  CONSTRAINT fk_ep_season FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE,
  CONSTRAINT fk_ep_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Legendas .vtt (episode_id = 0 quando pertencem ao filme)
CREATE TABLE IF NOT EXISTS subtitles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  video_id INT UNSIGNED NOT NULL,
  episode_id INT UNSIGNED NOT NULL DEFAULT 0,
  lang VARCHAR(10) NOT NULL DEFAULT 'pt-BR',
  label VARCHAR(40) NOT NULL DEFAULT 'Português',
  file VARCHAR(80) NOT NULL,
  INDEX idx_sub_video (video_id, episode_id),
  CONSTRAINT fk_sub_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS favorites (
  profile_id INT UNSIGNED NOT NULL,
  video_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (profile_id, video_id),
  INDEX idx_fav_video (video_id),
  CONSTRAINT fk_fav_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS watch_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profile_id INT UNSIGNED NOT NULL,
  video_id INT UNSIGNED NOT NULL,
  episode_id INT UNSIGNED NOT NULL DEFAULT 0,
  position_sec INT UNSIGNED NOT NULL DEFAULT 0,
  duration_sec INT UNSIGNED NOT NULL DEFAULT 0,
  completed TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hist (profile_id, video_id, episode_id),
  INDEX idx_hist_recent (profile_id, updated_at),
  INDEX idx_hist_video (video_id),
  CONSTRAINT fk_hist_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Uma linha por visualização (alimenta o gráfico "visualizações por dia")
CREATE TABLE IF NOT EXISTS view_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  video_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_vl_date (viewed_at),
  INDEX idx_vl_video (video_id),
  CONSTRAINT fk_vl_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ratings (
  user_id INT UNSIGNED NOT NULL,
  video_id INT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, video_id),
  INDEX idx_rat_video (video_id),
  CONSTRAINT fk_rat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rat_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  video_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(1000) NOT NULL,
  status ENUM('visible','hidden','pending') NOT NULL DEFAULT 'visible',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_com_video (video_id, status, created_at),
  INDEX idx_com_status (status),
  CONSTRAINT fk_com_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE,
  CONSTRAINT fk_com_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  percent TINYINT UNSIGNED NOT NULL DEFAULT 10,
  valid_until DATE NULL,
  max_uses INT UNSIGNED NOT NULL DEFAULT 0,
  used INT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  status ENUM('pending','active','expired','cancelled','refunded') NOT NULL DEFAULT 'pending',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sub_user (user_id),
  INDEX idx_sub_status (status, ends_at),
  CONSTRAINT fk_subs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_subs_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  plan_id INT UNSIGNED NOT NULL,
  coupon_id INT UNSIGNED NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  method ENUM('manual','pix','mercadopago') NOT NULL DEFAULT 'manual',
  status ENUM('pending','approved','refunded','rejected') NOT NULL DEFAULT 'pending',
  gateway_id VARCHAR(80) NULL,
  pix_code TEXT NULL,
  gateway_payload MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pay_user (user_id),
  INDEX idx_pay_status (status, created_at),
  INDEX idx_pay_gateway (gateway_id),
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  INDEX idx_pr_token (token_hash),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_la_ip (ip, created_at),
  INDEX idx_la_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket CHAR(40) NOT NULL PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) NOT NULL PRIMARY KEY,
  v TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(120) NOT NULL,
  subtitle VARCHAR(255) NOT NULL DEFAULT '',
  image VARCHAR(190) NULL,
  video_id INT UNSIGNED NULL,
  link_url VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_ban_video FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NOT NULL DEFAULT '',
  entity_id INT UNSIGNED NULL,
  details VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_date (created_at),
  INDEX idx_log_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- type: comment | video | dmca
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('comment','video','dmca') NOT NULL DEFAULT 'comment',
  target_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  reporter_name VARCHAR(100) NOT NULL DEFAULT '',
  reporter_email VARCHAR(190) NOT NULL DEFAULT '',
  reason VARCHAR(80) NOT NULL DEFAULT '',
  details TEXT NULL,
  status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rep_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  subject VARCHAR(150) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cron_lock (
  name VARCHAR(40) NOT NULL PRIMARY KEY,
  locked_until DATETIME NULL,
  last_run DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Dados essenciais =====
INSERT IGNORE INTO plans (id, name, slug, level, price, period_days, description, features, highlight, sort_order) VALUES
(1, 'Grátis', 'gratis', 0, 0.00, 36500, 'Comece a assistir sem pagar nada.', 'Catálogo gratuito\nAté 2 perfis\nQualidade padrão', 0, 1),
(2, 'Básico', 'basico', 1, 19.90, 30, 'Mais títulos para toda a família.', 'Catálogo ampliado\nAté 3 perfis\nQualidade HD\nSem anúncios', 0, 2),
(3, 'Premium', 'premium', 2, 34.90, 30, 'A experiência completa, sem limites.', 'Catálogo completo\nAté 5 perfis\nQualidade máxima\nLançamentos em primeira mão', 1, 3);

INSERT IGNORE INTO categories (id, name, slug, description, sort_order) VALUES
(1, 'Ação', 'acao', 'Adrenalina do início ao fim.', 1),
(2, 'Aventura', 'aventura', 'Jornadas inesquecíveis.', 2),
(3, 'Animação', 'animacao', 'Mundos desenhados para encantar.', 3),
(4, 'Comédia', 'comedia', 'Para rir sem parar.', 4),
(5, 'Drama', 'drama', 'Histórias que emocionam.', 5),
(6, 'Ficção Científica', 'ficcao-cientifica', 'O futuro começa aqui.', 6),
(7, 'Terror', 'terror', 'Para quem tem coragem.', 7),
(8, 'Documentário', 'documentario', 'A vida como ela é.', 8),
(9, 'Família', 'familia', 'Diversão para todas as idades.', 9),
(10, 'Romance', 'romance', 'Histórias de amor.', 10),
(11, 'Suspense', 'suspense', 'Tensão e reviravoltas.', 11),
(12, 'Fantasia', 'fantasia', 'Magia e imaginação.', 12);

INSERT IGNORE INTO settings (k, v) VALUES
('site_name', 'ITAFLIX'),
('site_tagline', 'Filmes e séries para assistir quando e onde quiser'),
('seo_description', 'ITAFLIX: plataforma de streaming com filmes, séries e muito mais.'),
('accent_color', '#E50914'),
('accent_color_2', '#FF4D6D'),
('default_theme', 'dark'),
('logo', ''),
('favicon', ''),
('contact_email', ''),
('maintenance', '0'),
('allow_registration', '1'),
('require_email_verification', '0'),
('payment_mode', 'manual'),
('pix_key', ''),
('pix_instructions', 'Faça o PIX para a chave informada e aguarde a aprovação pela nossa equipe.'),
('mp_access_token', ''),
('mp_webhook_secret', ''),
('smtp_host', ''),
('smtp_port', '587'),
('smtp_user', ''),
('smtp_pass', ''),
('smtp_secure', 'tls'),
('mail_from', ''),
('mail_from_name', 'ITAFLIX'),
('terms_text', ''),
('privacy_text', ''),
('pseudo_cron', '1');

INSERT IGNORE INTO cron_lock (name) VALUES ('main');
