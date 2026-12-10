#!/usr/bin/env bash
# Fails when a hand-written source file is longer than the line cap.
#
# Usage: bin/check-file-size.sh [file ...]
#   With no arguments, checks every tracked source file.
#   LINE_CAP overrides the cap (default 900).

set -euo pipefail

cap="${LINE_CAP:-900}"

if [ "$#" -gt 0 ]; then
	files=("$@")
else
	mapfile -d '' files < <(git ls-files -z -- '*.php' '*.js' '*.css' '*.sh' '*.yml' '*.xml' '*.dist' '*.json')
fi

status=0

for file in "${files[@]}"; do
	lines=$(wc -l < "$file")

	if [ "$lines" -gt "$cap" ]; then
		echo "$file has $lines lines; the cap is $cap. Split it along its existing seams."
		status=1
	fi
done

if [ "$status" -eq 0 ]; then
	echo "All ${#files[@]} files are within the $cap-line cap."
fi

exit "$status"
