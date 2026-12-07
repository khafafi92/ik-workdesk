#!/bin/sh
set -eu

ocrmypdf --redo-ocr --output-type pdf --optimize 0 --jobs 1 -l ind+eng - /tmp/searchable.pdf
exec pdftotext -layout -enc UTF-8 /tmp/searchable.pdf -
