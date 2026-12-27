use laravel::cache;
use laravel::db::{self, col, values};
use laravel::time::ToSpan;
use serde::{Deserialize, Serialize};

use crate::config::table;
use crate::{Card, CardError, now};

const CACHE: &str = "card-to-card.cards";

/// It is short for a server whose cache another one can't clear, as with a store in the memory.
const CACHE_LIFE_IN_MINUTES: i64 = 1;

/// A row of the cards.
#[derive(db::FromRow, Serialize, Deserialize)]
struct StoredCard {
    id: i64,
    number: String,
    holder: String,
    bank: String,
    account: String,
    sheba: String,
    removed_at: Option<i64>,
}

impl From<StoredCard> for Card {
    fn from(row: StoredCard) -> Self {
        Self {
            id: row.id.to_string(),
            number: row.number,
            holder: row.holder,
            bank: row.bank,
            account: row.account,
            sheba: row.sheba,
        }
    }
}

fn stored() -> db::Builder {
    table(|tables| tables.cards)
}

/// The card with the id, unless it was removed.
fn present(id: &str) -> db::Builder {
    stored().filter(col("id").eq(id.parse::<i64>().unwrap_or(0)) & col("removed_at").is_null())
}

/// All cards, also the removed ones.
async fn cached() -> laravel::Result<Vec<StoredCard>> {
    cache::remember(CACHE, CACHE_LIFE_IN_MINUTES.minutes(), || async {
        stored().order_by("id").get().await
    })
    .await
}

/// Clears the cache, and again after the commit, because another request may have filled it with the old cards.
async fn forget() -> laravel::Result<()> {
    cache::forget(CACHE).await?;

    db::after_commit(|| async { cache::forget(CACHE).await.map(drop) }).await
}

/// The cards that customers pay to. They are cached for a minute, and a change with the functions here clears the cache.
///
/// # Errors
///
/// Returns the errors of the database and the cache.
pub async fn cards() -> laravel::Result<Vec<Card>> {
    let rows = cached().await?.into_iter();

    Ok(rows.filter(|row| row.removed_at.is_none()).map(Card::from).collect())
}

/// Adds a card, or brings back one that was removed, and returns it with its id. Customers see it when the bank's SMS of
/// the card is chosen in the app. The inner error tells what is wrong with the card.
///
/// # Errors
///
/// Returns the errors of the database and the cache.
pub async fn add_card(card: Card) -> laravel::Result<Result<Card, CardError>> {
    let card = card.cleaned();
    if let Err(wrong) = card.check() {
        return Ok(Err(wrong));
    }
    let same = stored().filter(col("number").eq(card.number.as_str()));
    let at = laravel::now();
    // The same id again, because the phone may still have the SMS that was chosen for it.
    let changed = same
        .clone()
        .filter(col("removed_at").is_not_null())
        .update(values! {
            holder: card.holder.as_str(),
            bank: card.bank.as_str(),
            account: card.account.as_str(),
            sheba: card.sheba.as_str(),
            removed_at: None::<i64>,
            updated_at: at.clone(),
        })
        .await?;
    if changed == 0 {
        let added = stored()
            .insert_or_ignore(values! {
                number: card.number.as_str(),
                holder: card.holder.as_str(),
                bank: card.bank.as_str(),
                account: card.account.as_str(),
                sheba: card.sheba.as_str(),
                created_at: at.clone(),
                updated_at: at,
            })
            .await?;
        if added == 0 {
            return Ok(Err(CardError::Taken));
        }
    }
    forget().await?;
    let row: StoredCard = same.first_or_fail().await?;

    Ok(Ok(row.into()))
}

/// Changes what is written of the card with this id, and returns false when there is no such card. The number stays,
/// because the phone knows the card by it: for another number, add another card. The inner error tells what is wrong with
/// the card.
///
/// # Errors
///
/// Returns the errors of the database and the cache.
pub async fn change_card(card: Card) -> laravel::Result<Result<bool, CardError>> {
    let row: Option<StoredCard> = present(&card.id).first().await?;
    let Some(row) = row else {
        return Ok(Ok(false));
    };
    let card = Card {
        number: row.number,
        ..card
    }
    .cleaned();
    if let Err(wrong) = card.check() {
        return Ok(Err(wrong));
    }
    present(&card.id)
        .update(values! {
            holder: card.holder,
            bank: card.bank,
            account: card.account,
            sheba: card.sheba,
            updated_at: laravel::now(),
        })
        .await?;
    forget().await?;

    Ok(Ok(true))
}

/// Takes a card away from new payments, and returns false when there is no such card. A deposit to it still confirms the
/// payment that it was shown for.
///
/// # Errors
///
/// Returns the errors of the database and the cache.
pub async fn remove_card(id: &str) -> laravel::Result<bool> {
    let changed = present(id)
        .update(values! { removed_at: now(), updated_at: laravel::now() })
        .await?;
    forget().await?;

    Ok(changed == 1)
}

/// The ids of all cards, also of the removed ones, whose deposits may still come.
pub async fn known_cards() -> laravel::Result<Vec<String>> {
    Ok(cached().await?.iter().map(|row| row.id.to_string()).collect())
}
