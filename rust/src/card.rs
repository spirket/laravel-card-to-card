use std::fmt;

use serde::Serialize;

/// A card that customers pay to.
#[derive(Clone, Debug, Default, PartialEq, Eq, Serialize)]
pub struct Card {
    /// It never changes. [`add_card`](crate::add_card) gives it.
    pub id: String,
    /// The number, with or without spaces and dashes.
    pub number: String,
    /// Whose card it is. Customers compare it with what their bank shows.
    pub holder: String,
    /// The bank's name, or an empty text.
    pub bank: String,
    /// The number of the card's account, for customers who would rather transfer to it, or an empty text. The page
    /// shows it as it is written here.
    pub account: String,
    /// The account's Sheba (IBAN), with or without the `IR`, or an empty text.
    pub sheba: String,
}

/// What is wrong with a card.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum CardError {
    /// The number has a wrong digit.
    Number,
    /// The number is right, but another card has it.
    Taken,
    /// The holder is missing or too long.
    Holder,
    /// The bank's name is too long.
    Bank,
    /// The account number has something else than digits.
    Account,
    /// The Sheba has a wrong digit.
    Sheba,
}

impl CardError {
    /// The field of [`Card`] that is wrong.
    pub const fn field(self) -> &'static str {
        match self {
            Self::Number | Self::Taken => "number",
            Self::Holder => "holder",
            Self::Bank => "bank",
            Self::Account => "account",
            Self::Sheba => "sheba",
        }
    }
}

impl std::error::Error for CardError {}

impl fmt::Display for CardError {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        f.write_str(match self {
            Self::Number => "the card's number is wrong. Check each digit, because the customers pay to it",
            Self::Taken => "another card has this number",
            Self::Holder => "the card has no holder. The customers compare it with what their bank shows",
            Self::Bank => "the bank's name is too long",
            Self::Account => "the card's account number must have only digits, with dots or dashes between them",
            Self::Sheba => "the card's Sheba is wrong. Check each digit, because the customers pay to it",
        })
    }
}

impl Card {
    /// The card without what people write between the digits, which may be Persian ones.
    pub(crate) fn cleaned(self) -> Self {
        let mut number = latin(&self.number);
        number.retain(|digit| digit.is_ascii_digit());

        Self {
            id: self.id,
            number,
            holder: self.holder.trim().to_owned(),
            bank: self.bank.trim().to_owned(),
            account: latin(&self.account).trim().to_owned(),
            sheba: clean_sheba(&latin(&self.sheba)),
        }
    }

    /// Finds the first thing that is wrong, before a customer pays to a wrong card.
    pub(crate) fn check(&self) -> Result<(), CardError> {
        if !is_valid(&self.number) {
            Err(CardError::Number)
        } else if !(1..=100).contains(&self.holder.chars().count()) {
            Err(CardError::Holder)
        } else if self.bank.chars().count() > 50 {
            Err(CardError::Bank)
        } else if !self.account.is_empty() && (self.account.len() > 40 || !is_valid_account(&self.account)) {
            Err(CardError::Account)
        } else if !self.sheba.is_empty() && !is_valid_sheba(&self.sheba) {
            Err(CardError::Sheba)
        } else {
            Ok(())
        }
    }

    /// What the app needs to tell the cards apart.
    pub(crate) fn masked(&self) -> String {
        format!("{} **** **** {}", &self.number[..4], &self.number[12..])
    }
}

/// A text with Latin digits in place of the Persian and Arabic ones.
fn latin(text: &str) -> String {
    text.chars()
        .map(|letter| {
            ['۰', '٠']
                .into_iter()
                .filter_map(|zero| char::from_digit((letter as u32).checked_sub(zero as u32)?, 10))
                .next()
                .unwrap_or(letter)
        })
        .collect()
}

/// A number in groups of four, to read.
pub fn grouped(number: &str) -> String {
    let digits: Vec<char> = number.chars().collect();

    digits.chunks(4).map(String::from_iter).collect::<Vec<_>>().join(" ")
}

/// A Sheba with its `IR`, and without what people write between the digits.
pub fn clean_sheba(written: &str) -> String {
    let number = written.replace([' ', '-'], "").to_uppercase();

    if number.is_empty() || number.starts_with("IR") {
        number
    } else {
        format!("IR{number}")
    }
}

/// Whether a Sheba has 24 digits, of which the first two check the others as in every IBAN.
pub fn is_valid_sheba(sheba: &str) -> bool {
    let Some(digits) = sheba.strip_prefix("IR") else {
        return false;
    };
    if digits.len() != 24 || !digits.bytes().all(|digit| digit.is_ascii_digit()) {
        return false;
    }
    let (check, account) = digits.split_at(2);
    // IR is 1827.
    let rest = account
        .bytes()
        .chain(*b"1827")
        .chain(check.bytes())
        .fold(0, |rest, digit| (rest * 10 + u32::from(digit - b'0')) % 97);

    rest == 1
}

/// Whether an account number has only digits, with one dot, dash, slash, or space between them at most.
pub fn is_valid_account(number: &str) -> bool {
    number
        .split(['.', '-', '/', ' '])
        .all(|part| !part.is_empty() && part.bytes().all(|digit| digit.is_ascii_digit()))
}

/// Whether a number has 16 digits and the right last one, which is the Luhn check.
pub fn is_valid(number: &str) -> bool {
    let digits: Vec<u32> = number.chars().filter_map(|digit| digit.to_digit(10)).collect();
    let sum: u32 = digits
        .iter()
        .enumerate()
        .map(|(place, digit)| {
            let value = if place % 2 == 0 { digit * 2 } else { *digit };
            if value > 9 { value - 9 } else { value }
        })
        .sum();

    number.len() == 16 && digits.len() == 16 && sum.is_multiple_of(10)
}
