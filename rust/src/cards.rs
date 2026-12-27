use laravel::db::{self, col, values};

use crate::config::settings;
use crate::{Card, CardError, now};

/// What the ids of the manager's cards start with.
const OURS: &str = "panel-";

/// A row of `card_to_card_cards`.
#[derive(db::FromRow)]
struct StoredCard {
    id: i64,
    number: String,
    holder: String,
    bank: String,
    account: String,
    sheba: String,
}

impl From<StoredCard> for Card {
    fn from(row: StoredCard) -> Self {
        Self {
            id: format!("{OURS}{}", row.id),
            number: row.number,
            holder: row.holder,
            bank: row.bank,
            account: row.account,
            sheba: row.sheba,
        }
    }
}

fn stored() -> db::Builder {
    db::table("card_to_card_cards")
}

/// The card with the id, if the manager has it.
fn of_manager(id: &str) -> db::Builder {
    let row = id.strip_prefix(OURS).and_then(|row| row.parse::<i64>().ok());

    stored().filter(col("id").eq(row.unwrap_or(0)) & col("removed_at").is_null())
}

/// Whether the manager added the card, and so can change and remove it.
pub fn is_changeable(id: &str) -> bool {
    id.starts_with(OURS)
}

/// The cards that customers pay to: those of the settings, and then those that the manager added.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn cards() -> laravel::Result<Vec<Card>> {
    let settings = settings().await?;
    let fixed = &settings.0.cards;
    let rows: Vec<StoredCard> = stored()
        .filter(col("removed_at").is_null())
        .order_by("id")
        .get()
        .await?;
    let added = rows.into_iter().filter(|row| !has_number(fixed, &row.number));

    Ok(fixed.iter().cloned().chain(added.map(Card::from)).collect())
}

fn has_number(cards: &[Card], number: &str) -> bool {
    cards.iter().any(|card| card.number == number)
}

/// Adds a card, or brings back one that was removed, and returns it with its new id. Customers see it when the bank's SMS
/// of the card is chosen in the app. The inner error tells what is wrong with the card.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn add_card(card: Card) -> laravel::Result<Result<Card, CardError>> {
    let card = card.cleaned();
    if let Err(wrong) = card.check() {
        return Ok(Err(wrong));
    }
    if has_number(&settings().await?.0.cards, &card.number) {
        return Ok(Err(CardError::Taken));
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
    let row: StoredCard = same.first_or_fail().await?;

    Ok(Ok(row.into()))
}

/// Changes what is written of the card with this id, and returns false when the manager has no such card. The number
/// stays, because the phone knows the card by it: for another number, add another card. The inner error tells what is
/// wrong with the card.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn change_card(card: Card) -> laravel::Result<Result<bool, CardError>> {
    let row: Option<StoredCard> = of_manager(&card.id).first().await?;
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
    of_manager(&card.id)
        .update(values! {
            holder: card.holder,
            bank: card.bank,
            account: card.account,
            sheba: card.sheba,
            updated_at: laravel::now(),
        })
        .await?;

    Ok(Ok(true))
}

/// Takes a card of the manager away from new payments, and returns false when there is no such card. A deposit to it still
/// confirms the payment that it was shown for.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn remove_card(id: &str) -> laravel::Result<bool> {
    let changed = of_manager(id)
        .update(values! { removed_at: now(), updated_at: laravel::now() })
        .await?;

    Ok(changed == 1)
}

/// The ids of all cards, also of the removed ones, whose deposits may still come.
pub async fn known_cards() -> laravel::Result<Vec<String>> {
    let rows: Vec<i64> = stored().order_by("id").pluck("id").await?;
    let settings = settings().await?;
    let fixed = settings.0.cards.iter().map(|card| card.id.clone());

    Ok(fixed.chain(rows.iter().map(|row| format!("{OURS}{row}"))).collect())
}
