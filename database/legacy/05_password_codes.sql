-- KitaKita update 5: a third kind of one-time code, for changing the password while logged in.
ALTER TABLE mobile_otps
  MODIFY purpose ENUM('verify','reset','change') NOT NULL DEFAULT 'verify';
