use std::sync::LazyLock;

use fancy_regex::{Captures, Regex};

use crate::card::{Card, latin_digit};

/// What a bank's message says. Amounts are in rials.
#[derive(Default)]
pub struct BankSms {
    pub deposit: bool,
    pub amount: Option<i64>,
    pub balance: Option<i64>,
    /// The account that the message names, or an empty text.
    pub account: String,
    pub payer_card: Option<String>,
    pub payer_name: Option<String>,
}

/// Far more than a bank writes, so that nobody can keep the patterns busy.
const MOST: usize = 2000;

// The messages of Iranian banks share these words and shapes, so no bank is known by name. The app for Android has the
// same patterns, and testdata/sms.json has what Go, Rust, and PHP must read alike.
macro_rules! number {
    () => {
        r"(?<![\d/:.])\d{4,15}(?![\d/:])"
    };
}
macro_rules! after_name {
    () => {
        "به|در|از|مبلغ|واریز|نشست|شد|شماره|کارت|حساب|بابت|با|تاریخ|ساعت|موجودی|مانده|انتقال"
    };
}
macro_rules! patterns {
    ($($name:ident = $source:expr;)+) => {
        $(static $name: LazyLock<Regex> = LazyLock::new(|| Regex::new($source).expect("a pattern of this file"));)+
    };
}

patterns! {
    OTP = "رمز|پویا|کد (?:تایید|تأیید|فعال|ورود)";
    COMES_IN = "واریز|نشست|بستانکار";
    GOES_OUT = "برداشت|خرید|کسر|بدهکار|انتقال از";
    MAY_COME_IN = "واریز|نشست|بستانکار|مانده|موجودی|به حساب";
    BALANCE = r"(?:مانده|موجودی)[^\d\n+-]{0,20}\+?(-?\d+)-?";
    ACCOUNT = r"(?:حساب|سپرده|کارت)[\s:#*]{0,6}(?:شماره|شما)?[\s:]{0,4}([\d*xX.-]{4,30})";
    SIGNED = r"(?<![^\s:])([+-])\s?(?!98\d{10})(\d{4,15})(?![\d/:])|(?<![\d/:.*-])(\d{4,15})([+-])(?!\S)";
    NAMED = concat!(r"مبلغ[\s:]*(", number!(), ")");
    WITH_UNIT = concat!("(", number!(), r")\s*(?:ریال|تومان)");
    AFTER_WORD = concat!(r"(?:واریز|نشست|بستانکار)[^\d]{0,20}(", number!(), ")");
    ANY_NUMBER = number!();
    THOUSANDS = r"(?<=\d)[,٬،](?=\d{3}(?!\d))";
    PAYER_CARD = r"(?:از(?: شماره)? کارت|کارت (?:مبدا|مبدأ|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده)))(?: شماره)?[\s:#]{0,4}([\d*xX.-]{4,30}(?: [\d*xX]{4}(?![\d*xX]))*)";
    // The name ends at a number, a line, a mark, or a word that goes on with the message.
    PAYER_NAME = concat!(
        r"(?:از طرف|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده))[ :]*((?!(?:", after_name!(),
        r")(?![\p{L}\p{M}]))[\p{L}\p{M}]+(?: +[\p{L}\p{M}]+){0,7}?)(?= +(?:", after_name!(),
        r")(?![\p{L}\p{M}])| *(?:[^\p{L}\p{M} ]|\z))"
    );
}

/// The first match, or none also when it takes too long.
fn find<'text>(pattern: &Regex, text: &'text str) -> Option<Captures<'text, str>> {
    pattern.captures(text).ok().flatten()
}

fn has(pattern: &Regex, text: &str) -> bool {
    find(pattern, text).is_some()
}

/// The part of the first match, or an empty text.
fn part<'text>(pattern: &Regex, text: &'text str) -> &'text str {
    find(pattern, text)
        .and_then(|found| found.get(1))
        .map_or("", |part| part.as_str())
}

/// The text with a space in place of a group of the match.
fn without(text: &str, found: &Captures<'_, str>, group: usize) -> String {
    let mut rest = text.to_owned();
    if let Some(part) = found.get(group) {
        rest.replace_range(part.range(), " ");
    }

    rest
}

/// None when the message isn't about money that moved in an account. A pattern of the site comes first.
pub fn read(message: &str, patterns: &[String]) -> Option<BankSms> {
    if message.chars().count() > MOST {
        return None;
    }
    let text = clean(message);
    if has(&OTP, &text) {
        return None;
    }
    if let Some(sms) = patterns.iter().find_map(|own| read_own(&text, own)) {
        return Some(sms);
    }

    let mut sms = parse(&text)?;
    if !sms.deposit {
        return Some(sms);
    }
    // The card of who paid isn't the shop's own, so the account is looked for without it.
    if let Some(rest) = find(&PAYER_CARD, &text).and_then(|found| parse(&without(&text, &found, 0))) {
        sms = rest;
    }
    sms.payer_card = last_four(part(&PAYER_CARD, &text));
    sms.payer_name = name(part(&PAYER_NAME, &text));

    Some(sms)
}

fn parse(text: &str) -> Option<BankSms> {
    let in_tomans = in_tomans(text);
    let mut sms = BankSms::default();
    let mut rest = text.to_owned();
    if let Some(found) = find(&BALANCE, text) {
        sms.balance = rials(&found[1], in_tomans);
        rest = without(text, &found, 0);
    }
    if let Some(found) = find(&ACCOUNT, &rest) {
        found[1].trim_matches(['.', '-']).clone_into(&mut sms.account);
        rest = without(&rest, &found, 1);
    }

    let group = |found: &Captures<'_, str>, first: usize, second: usize| {
        let part = found.get(first).or_else(|| found.get(second));

        part.map(|part| part.as_str().to_owned()).unwrap_or_default()
    };
    let sign = find(&SIGNED, &rest);
    sms.deposit = match &sign {
        Some(sign) => group(sign, 1, 4) == "+",
        None if has(&COMES_IN, &rest) => !has(&GOES_OUT, &rest),
        None if has(&GOES_OUT, &rest) => false,
        None => return None,
    };
    let amount = match &sign {
        Some(sign) => group(sign, 2, 3),
        None => [&NAMED, &WITH_UNIT, &AFTER_WORD]
            .into_iter()
            .map(|place| part(place, &rest))
            .find(|amount| !amount.is_empty())
            .unwrap_or_default()
            .to_owned(),
    };
    sms.amount = rials(&amount, in_tomans);

    Some(sms)
}

/// Reads a deposit with a pattern of the site. One that is wrong is passed over, so that it can't stop the others.
fn read_own(text: &str, own: &str) -> Option<BankSms> {
    let pattern = Regex::new(own).ok()?;
    let found = find(&pattern, text)?;
    let group = |name: &str| found.name(name).map(|part| part.as_str());
    let in_tomans = group("unit").map_or_else(|| in_tomans(text), |unit| unit.starts_with(['t', 'T', 'ت']));

    Some(BankSms {
        deposit: true,
        amount: Some(rials(group("amount")?, in_tomans)?),
        balance: rials(group("balance").unwrap_or_else(|| part(&BALANCE, text)), in_tomans),
        account: group("account")
            .unwrap_or_else(|| part(&ACCOUNT, text).trim_matches(['.', '-']))
            .to_owned(),
        payer_card: last_four(group("payerCard").unwrap_or_else(|| part(&PAYER_CARD, text))),
        payer_name: name(group("payerName").unwrap_or_else(|| part(&PAYER_NAME, text))),
    })
}

/// Whether a message that couldn't be read looks like it tells of a deposit, so that a person should know of it.
pub fn may_be_deposit(message: &str) -> bool {
    let text = clean(message);

    message.chars().count() <= MOST
        && has(&MAY_COME_IN, &text)
        && !has(&OTP, &text)
        && !has(&GOES_OUT, &text)
        && has(&ANY_NUMBER, &text)
}

/// A message that has both units or none is in rials, as almost all of the banks write.
fn in_tomans(text: &str) -> bool {
    text.contains("تومان") && !text.contains("ریال")
}

fn rials(digits: &str, in_tomans: bool) -> Option<i64> {
    let value: i64 = digits.parse().ok()?;

    (value.abs() <= 1_000_000_000_000_000).then_some(if in_tomans { value * 10 } else { value })
}

/// None when the message hides them, or shows only the first digits.
fn last_four(card: &str) -> Option<String> {
    let card = card.trim_end_matches(['.', '-']);
    let four = card.get(card.len().checked_sub(4)?..)?;

    four.bytes().all(|byte| byte.is_ascii_digit()).then(|| four.to_owned())
}

fn name(text: &str) -> Option<String> {
    let name: String = text
        .split_whitespace()
        .collect::<Vec<_>>()
        .join(" ")
        .chars()
        .take(100)
        .collect();

    (!name.is_empty()).then_some(name)
}

/// The text with Latin digits without separators, Persian letters, and no invisible marks.
fn clean(message: &str) -> String {
    let text: String = message
        .chars()
        .filter_map(|letter| match letter {
            'ي' | 'ى' => Some('ی'),
            'ك' => Some('ک'),
            '\u{200c}' | '\u{a0}' | '\t' => Some(' '),
            '\r' | '\u{61c}' | '\u{200e}' | '\u{200f}' | '\u{202a}'..='\u{202e}' | '\u{2066}'..='\u{2069}' => None,
            '−' | '–' => Some('-'),
            letter => Some(latin_digit(letter)),
        })
        .collect();

    THOUSANDS.replace_all(&text, "").into_owned()
}

/// Whether an account in a message, which may hide some digits, is the one that is written here.
fn names(account: &str, written: &str) -> bool {
    let digits: String = written.chars().filter(char::is_ascii_digit).collect();
    let mut parts = account
        .split(|letter: char| !letter.is_ascii_digit())
        .filter(|part| !part.is_empty());
    let Some(first) = parts.next().filter(|_| !digits.is_empty()) else {
        return false;
    };
    let last = parts.next_back().unwrap_or(first);
    // Some banks leave out the zeros or the branch of an account.
    if account == first && first.len() > 4 {
        return digits.contains(first);
    }

    match (account.starts_with(first), account.ends_with(last)) {
        (_, true) if first == account => digits.ends_with(last),
        (true, true) => digits.starts_with(first) && digits.ends_with(last),
        (true, false) => digits.starts_with(first),
        (false, true) => digits.ends_with(last),
        (false, false) => false,
    }
}

impl Card {
    /// Whether an account in a message is this card's.
    pub(crate) fn has(&self, account: &str) -> bool {
        let account = account.replace(['.', '-'], "");
        // A longer part of a card's number is more likely another account.
        let of_card = matches!(account.len(), 4 | 16) || account.contains(['*', 'x', 'X']);

        of_card && names(&account, &self.number) || names(&account, &self.account) || names(&account, &self.sheba)
    }
}
