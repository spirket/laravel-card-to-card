//! What the languages share is copied here, because a crate can't have files from outside its directory.

use std::fs;
use std::path::Path;

fn read(path: &str) -> Vec<u8> {
    let path = Path::new(env!("CARGO_MANIFEST_DIR")).join(path);

    fs::read(&path).unwrap_or_else(|error| panic!("{}: {error}", path.display()))
}

#[test]
fn the_copies_are_the_same() {
    for file in [
        "LICENSE",
        "resources/pay.css",
        "resources/pay.js",
        "resources/phones.css",
        "resources/phones.js",
        "resources/cards.js",
        "resources/fonts/lalezar.woff2",
        "resources/fonts/vazirmatn.woff2",
        "resources/fonts/OFL.txt",
    ] {
        assert!(read(file) == read(&format!("../{file}")), "copy {file} again");
    }
}

/// The views of the languages are written apart. This finds a sentence that was changed in one of them only.
#[test]
fn the_views_say_the_same_as_in_php() {
    let words = |file: &str| {
        let text = String::from_utf8(read(file)).unwrap();
        let start = text.find("<!DOCTYPE").unwrap();

        text[start..]
            .split(|letter| !('\u{600}'..='\u{6ff}').contains(&letter))
            .filter(|word| !word.is_empty())
            .map(str::to_owned)
            .collect::<Vec<_>>()
            .join(" ")
    };
    for page in ["pay", "phones", "cards"] {
        assert_eq!(
            words(&format!("views/{page}.html")),
            words(&format!("../php/resources/views/{page}.blade.php"))
        );
    }
}
