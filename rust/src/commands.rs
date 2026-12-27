use laravel::console::{Console, command};
use laravel::time::Dates;
use qrcode::{Color, QrCode};

use crate::{pair, phones, revoke};

/// Connect a phone that tells this site about deposits.
#[command("card-to-card:pair")]
pub async fn pair_phone(
    /// A name to know the phone by.
    #[arg(default_value = "Phone")]
    name: String,
    console: &mut Console,
) -> laravel::Result<()> {
    let link = pair(&name).await?;
    console.line("Open the app in the next 10 minutes, and scan this or enter the two below:");
    console.new_line();
    console.line(terminal(&link.squares()?));
    console.new_line();
    console.line(format!("  Address: {}", link.address));
    console.line(format!("  Code:    {}", link.code));

    Ok(())
}

/// Draws a QR code with two of its rows on each line. The light parts are drawn, because most terminals are dark.
fn terminal(code: &QrCode) -> String {
    let size = code.width();
    // Two empty squares are on each side.
    let dark = |x: usize, y: usize| {
        (2..size + 2).contains(&x) && (2..size + 2).contains(&y) && code[(x - 2, y - 2)] == Color::Dark
    };
    let lines: Vec<String> = (0..size + 4)
        .step_by(2)
        .map(|y| {
            (0..size + 4)
                .map(|x| match (dark(x, y), dark(x, y + 1)) {
                    (true, true) => ' ',
                    (true, false) => '▄',
                    (false, true) => '▀',
                    (false, false) => '█',
                })
                .collect()
        })
        .collect();

    lines.join("\n")
}

/// List the phones that tell this site about deposits.
#[command("card-to-card:phones")]
pub async fn list_phones(
    /// The id of a phone to cut off.
    #[arg(long, value_name = "ID")]
    revoke: Option<i64>,
    console: &mut Console,
) -> laravel::Result<u8> {
    if let Some(phone) = revoke {
        if !self::revoke(phone).await? {
            console.error("No connected phone has this id.");
            return Ok(1);
        }
        console.success("The phone is cut off.");

        return Ok(0);
    }
    console.table(
        ["Id", "Name", "Cards", "Last seen"],
        phones().await?.into_iter().map(|phone| {
            [
                phone.id.to_string(),
                phone.name,
                phone.cards.join(", "),
                phone.last_seen_at.for_humans(),
            ]
        }),
    );

    Ok(0)
}
