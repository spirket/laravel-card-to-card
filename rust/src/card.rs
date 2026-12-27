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
}

impl Card {
    /// The number in groups of four, to read.
    pub(crate) fn grouped(&self) -> String {
        let digits: Vec<char> = self.number.chars().collect();

        digits.chunks(4).map(String::from_iter).collect::<Vec<_>>().join(" ")
    }

    /// What the app needs to tell the cards apart.
    pub(crate) fn masked(&self) -> String {
        format!("{} **** **** {}", &self.number[..4], &self.number[12..])
    }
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
