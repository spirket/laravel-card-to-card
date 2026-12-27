//! What the languages share is copied here, because a crate can't have files from outside its directory.

use std::fs;
use std::path::{Path, PathBuf};

fn root() -> &'static Path {
    Path::new(env!("CARGO_MANIFEST_DIR"))
}

/// The files below a directory, by their paths in it.
fn files(directory: &Path) -> Vec<PathBuf> {
    let mut all = Vec::new();
    let mut open = vec![directory.to_owned()];
    while let Some(next) = open.pop() {
        for entry in fs::read_dir(&next).unwrap_or_else(|error| panic!("{}: {error}", next.display())) {
            let path = entry.unwrap().path();
            if path.is_dir() {
                open.push(path);
            } else {
                all.push(path.strip_prefix(directory).unwrap().to_owned());
            }
        }
    }
    all.sort();

    all
}

#[test]
fn the_copies_are_the_same() {
    let (ours, theirs) = (root().join("resources"), root().join("../resources"));
    assert_eq!(files(&ours), files(&theirs), "copy resources/ again");
    for file in files(&ours) {
        assert!(
            fs::read(ours.join(&file)).unwrap() == fs::read(theirs.join(&file)).unwrap(),
            "copy {} again",
            file.display()
        );
    }
    let license = |directory: &str| fs::read(root().join(directory).join("LICENSE")).unwrap();
    assert!(license(".") == license(".."), "copy LICENSE again");
}

/// A file that the command doesn't know would never reach an application.
#[test]
fn the_command_has_all_the_files() {
    let source = fs::read_to_string(root().join("src/publish.rs")).unwrap();
    for file in files(&root().join("resources/samples/views"))
        .iter()
        .chain(&files(&root().join("resources/samples/public")))
        .chain(&files(&root().join("database/migrations")))
    {
        assert!(
            source.contains(&format!("\"{}\"", file.display())),
            "{} is missing",
            file.display()
        );
    }
}
