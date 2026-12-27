use std::fmt::Write;

use base64::prelude::{BASE64_STANDARD, Engine};
use laravel::db::{self, col, values};
use laravel::http::Request;
use laravel::prelude::route;
use laravel::time::{Dates, Timestamp, ToSpan};
use p256::ecdsa::signature::Verifier;
use p256::ecdsa::{Signature, VerifyingKey};
use p256::pkcs8::{DecodePublicKey, EncodePublicKey, LineEnding};
use qrcode::{Color, EcLevel, QrCode};
use rand::seq::IndexedRandom;
use serde::ser::{Error, SerializeStruct};
use serde::{Serialize, Serializer};
use sha2::{Digest, Sha256};

use crate::config::{CardToCardConfig, seconds, settings, table};
use crate::iphone::{Heard, SmsKind};
use crate::{now, phone_api};

/// Without the letters and digits that look alike.
const ALPHABET: &[u8] = b"23456789ABCDEFGHJKMNPQRSTUVWXYZ";

const CODE_LIFE_IN_MINUTES: i64 = 10;

/// How many seconds a phone's clock may be from the server's. The app corrects its own after a refusal.
pub const PHONE_CLOCK: i64 = 300;

/// A connected phone, which may tell this site about deposits.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct Phone {
    /// Its number, for [`revoke`].
    pub id: i64,
    /// The name that the manager gave it.
    pub name: String,
    /// The ids of the cards whose SMS come to it.
    pub cards: Vec<String>,
    /// When it last spoke.
    pub last_seen_at: Timestamp,
    /// It spoke within [`phone_timeout`](crate::CardToCardConfig::phone_timeout). An iPhone is always online, because it
    /// speaks only when an SMS comes.
    pub online: bool,
    /// It was connected with [`pair_iphone`](crate::pair_iphone).
    pub iphone: bool,
    /// What the last message of an iPhone was, or none for a phone with the app.
    pub last_sms: Option<SmsKind>,
}

/// A row of a device that spoke at least once.
#[derive(db::FromRow)]
pub struct Device {
    pub id: i64,
    name: String,
    /// Of a phone with the app.
    public_key: Option<String>,
    /// Of an iPhone.
    key_hash: Option<String>,
    pub heard: Option<String>,
    pub cards: String,
    last_seen_at: i64,
}

pub fn all_devices() -> db::Builder {
    table(|tables| tables.devices)
}

/// The phones that spoke at least once.
pub fn devices() -> db::Builder {
    all_devices().filter(col("last_seen_at").is_not_null() & col("revoked_at").is_null())
}

/// The connected phones.
///
/// # Errors
///
/// Returns the errors of the database and of the settings.
pub async fn phones() -> laravel::Result<Vec<Phone>> {
    phones_of(&settings().await?).await
}

pub async fn phones_of(config: &CardToCardConfig) -> laravel::Result<Vec<Phone>> {
    let since = now() - seconds(config.phone_timeout);
    let rows: Vec<Device> = devices().order_by("id").get().await?;

    rows.into_iter()
        .map(|row| {
            let iphone = row.key_hash.is_some();

            Ok(Phone {
                id: row.id,
                name: row.name,
                cards: serde_json::from_str(&row.cards)?,
                last_seen_at: Timestamp::from_second(row.last_seen_at)?,
                online: iphone || row.last_seen_at >= since,
                iphone,
                last_sms: Heard::parse(row.heard.as_deref())?.last,
            })
        })
        .collect()
}

/// Writes the phone as the JSON API has it, with the time in Unix seconds.
impl Serialize for Phone {
    fn serialize<S: Serializer>(&self, serializer: S) -> Result<S::Ok, S::Error> {
        let mut phone = serializer.serialize_struct("Phone", 7)?;
        phone.serialize_field("id", &self.id)?;
        phone.serialize_field("name", &self.name)?;
        phone.serialize_field("cards", &self.cards)?;
        phone.serialize_field("last_seen_at", &self.last_seen_at.as_second())?;
        phone.serialize_field("online", &self.online)?;
        phone.serialize_field("iphone", &self.iphone)?;
        phone.serialize_field("last_sms", &self.last_sms)?;
        phone.end()
    }
}

/// What connects one phone to this site, once, in the next ten minutes. Whoever has it can confirm payments, so show it
/// only to the shop's manager. Its JSON has everything that a page needs, with the QR code as the address of a picture.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct PairingLink {
    /// The phone's number, for [`connected`].
    pub phone: i64,
    /// The site's address, for a person who types it.
    pub address: String,
    /// The code, for a person who types it.
    pub code: String,
    /// When the code stops working.
    pub expires_at: Timestamp,
}

/// Makes a link, a QR code, and a code that connect one phone. Only the code's hash is stored.
///
/// # Errors
///
/// Returns the errors of the database, and one when the application has no [`phone_routes`](crate::phone_routes).
pub async fn pair(name: &str) -> laravel::Result<PairingLink> {
    let address = route!(phone_api::home).map_err(|_| no_address())?;
    let code: String = {
        let mut random = rand::rng();
        (0..10)
            .filter_map(|_| ALPHABET.choose(&mut random))
            .map(|letter| char::from(*letter))
            .collect()
    };
    let at = laravel::now();
    let expires_at = at.plus(CODE_LIFE_IN_MINUTES.minutes()).timestamp();
    let phone = all_devices()
        .insert_get_id(
            values! {
                name: name,
                code_hash: hash(code.as_bytes()),
                code_expires_at: expires_at.as_second(),
                cards: "[]",
                created_at: at.clone(),
                updated_at: at,
            },
            "id",
        )
        .await?;

    Ok(PairingLink {
        phone,
        address,
        code: format!("{}-{}", &code[..5], &code[5..]),
        expires_at,
    })
}

pub fn no_address() -> laravel::Error {
    laravel::Error::msg("card-to-card: the phone has no address yet. Add phone_routes to the routes of the application")
}

impl PairingLink {
    /// Opens the app on a phone that has it, and connects it after a question.
    pub fn url(&self) -> String {
        format!(
            "card-to-card://pair?site={}&code={}",
            encoded(&self.address),
            encoded(&self.code)
        )
    }

    /// The link as a QR code, in SVG. Its colours are fixed, because cameras need a light background.
    ///
    /// # Errors
    ///
    /// Returns an error when the site's address is too long for a QR code.
    pub fn qr(&self) -> laravel::Result<String> {
        let code = self.squares()?;
        let size = code.width();
        let mut path = String::new();
        for y in 0..size {
            for x in 0..size {
                if code[(x, y)] == Color::Dark {
                    let _ = write!(path, "M{x} {y}h1v1h-1z");
                }
            }
        }
        let side = size + 8; // four empty squares on each side

        Ok(format!(
            r##"<svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -4 {side} {side}" shape-rendering="crispEdges" role="img" aria-label="QR"><path fill="#fff" d="M-4-4h{side}v{side}h-{side}z"/><path fill="#0a0b0d" d="{path}"/></svg>"##
        ))
    }

    pub(crate) fn squares(&self) -> laravel::Result<QrCode> {
        Ok(QrCode::with_error_correction_level(self.url(), EcLevel::M)?)
    }
}

/// Writes the link with its URL and QR code.
impl Serialize for PairingLink {
    fn serialize<S: Serializer>(&self, serializer: S) -> Result<S::Ok, S::Error> {
        let picture = BASE64_STANDARD.encode(self.qr().map_err(S::Error::custom)?);
        let mut link = serializer.serialize_struct("PairingLink", 6)?;
        link.serialize_field("phone", &self.phone)?;
        link.serialize_field("address", &self.address)?;
        link.serialize_field("code", &self.code)?;
        link.serialize_field("url", &self.url())?;
        link.serialize_field("expires_at", &self.expires_at.as_second())?;
        link.serialize_field("qr", &format!("data:image/svg+xml;base64,{picture}"))?;
        link.end()
    }
}

/// Whether the phone of a [`PairingLink`] or of an [`IPhoneKey`](crate::IPhoneKey) has used it.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn connected(phone: i64) -> laravel::Result<bool> {
    devices().filter(col("id").eq(phone)).exists().await
}

/// Cuts a phone off, for example a lost one. It returns false when no connected phone has the id.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn revoke(phone: i64) -> laravel::Result<bool> {
    let changed = all_devices()
        .filter(col("id").eq(phone) & col("revoked_at").is_null())
        .update(values! { revoked_at: now(), updated_at: laravel::now() })
        .await?;

    Ok(changed == 1)
}

/// Gives the phone that has the code its place, and returns its id, or none when the code or the key is wrong. The phone
/// keeps its private key, so what is stored here can't make a deposit.
pub async fn connect(code: &str, public_key: &str) -> laravel::Result<Option<i64>> {
    let key = BASE64_STANDARD
        .decode(public_key)
        .ok()
        .and_then(|der| VerifyingKey::from_public_key_der(&der).ok());
    let Some(key) = key else {
        return Ok(None);
    };
    let code = code.replace(['-', ' '], "").to_uppercase();
    let id: Option<i64> = all_devices()
        .filter(col("code_hash").eq(hash(code.as_bytes())) & col("code_expires_at").ge(now()))
        .filter(col("revoked_at").is_null())
        .value("id")
        .await?;
    let Some(id) = id else {
        return Ok(None);
    };
    // The code goes away with its first use, whoever asks at the same time.
    let changed = all_devices()
        .filter(col("id").eq(id) & col("code_hash").is_not_null())
        .update(values! {
            code_hash: None::<String>,
            code_expires_at: None::<i64>,
            last_seen_at: now(),
            updated_at: laravel::now(),
            public_key: key.to_public_key_pem(LineEnding::LF)?,
        })
        .await?;

    Ok((changed == 1).then_some(id))
}

/// Why a phone's request was refused.
pub enum Refused {
    Unauthorized,
    /// The phone's clock is wrong.
    Clock,
}

/// The phone that signed a request. The action, which is the last part of the address, is signed too.
pub async fn authenticate(request: &Request, action: &str, body: &[u8]) -> laravel::Result<Result<i64, Refused>> {
    let header = |name: &str| request.header(name).unwrap_or_default();
    let time = header("x-card-to-card-time");
    let signature = BASE64_STANDARD
        .decode(header("x-card-to-card-signature"))
        .ok()
        .and_then(|der| Signature::from_der(&der).ok());
    let id = header("x-card-to-card-device").parse::<i64>();
    let (Ok(id), Ok(sent), Some(signature)) = (id, time.parse::<i64>(), signature) else {
        return Ok(Err(Refused::Unauthorized));
    };
    let device: Option<Device> = devices().filter(col("id").eq(id)).first().await?;
    let signed = format!("{action}\n{time}\n{}", hash(body));
    let genuine = device
        .and_then(|device| VerifyingKey::from_public_key_pem(&device.public_key?).ok())
        .is_some_and(|key| key.verify(signed.as_bytes(), &signature).is_ok());
    if !genuine {
        return Ok(Err(Refused::Unauthorized));
    }
    if now().abs_diff(sent) > PHONE_CLOCK.unsigned_abs() {
        return Ok(Err(Refused::Clock));
    }

    Ok(Ok(id))
}

/// Notes that a phone spoke, and the cards whose SMS come to it.
pub async fn seen(phone: i64, cards: &[String]) -> laravel::Result<()> {
    all_devices()
        .filter(col("id").eq(phone))
        .update(values! { last_seen_at: now(), cards: serde_json::to_string(cards)?, updated_at: laravel::now() })
        .await?;

    Ok(())
}

pub fn hash(content: &[u8]) -> String {
    Sha256::digest(content)
        .iter()
        .fold(String::with_capacity(64), |mut text, byte| {
            let _ = write!(text, "{byte:02x}");
            text
        })
}

/// A text as a value in a URL's query.
fn encoded(text: &str) -> String {
    text.bytes().fold(String::new(), |mut url, byte| {
        if byte.is_ascii_alphanumeric() || b"-_.~".contains(&byte) {
            url.push(char::from(byte));
        } else {
            let _ = write!(url, "%{byte:02X}");
        }
        url
    })
}
