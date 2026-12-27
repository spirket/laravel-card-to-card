/// A card that customers pay to.
#[derive(Clone, Debug, Default, PartialEq, Eq)]
pub struct Card {
    /// A short name that never changes, such as `main`.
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

impl Card {
    /// What the app needs to tell the cards apart.
    pub(crate) fn masked(&self) -> String {
        format!("{} **** **** {}", &self.number[..4], &self.number[12..])
    }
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
