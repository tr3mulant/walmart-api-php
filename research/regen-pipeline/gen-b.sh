#!/bin/sh
# usage: gen-b.sh <generator> <specdir> <outroot> [extra args...]
# Generates each in-scope API with stock templates, openapi-generator 7.28.0. Retries with --skip-validate-spec if validation fails.
G=$1; SPECS=$2; OUT=$3; shift 3
S=/tmp/claude-1000/-home-tr3mulant-irongateenterprises-walmart-api-php/9de4f938-9fe1-4a4c-8178-c38b2aee9e1c/scratchpad/regen
for f in us/auth us/items us/inventory us/feeds us/settings us/orders ca/items ca/inventory ca/feeds ca/orders; do
  c=$(echo ${f%/*} | tr a-z A-Z); a=$(echo ${f#*/} | sed 's/./\U&/'); ns="Walmart\\$c\\$a"
  run() { docker run --rm -u $(id -u) -v $S:$S openapitools/openapi-generator-cli:v7.28.0 generate -g $G -i $SPECS/$f.json -o $OUT/$c/$a --invoker-package "$ns" --additional-properties variableNamingConvention=camelCase "$@"; }
  start=$(date +%s.%N)
  if run "$@" > $OUT/log-$c-$a.txt 2>&1; then v=pass; else v=FAIL; run --skip-validate-spec "$@" >> $OUT/log-$c-$a.txt 2>&1 || v="$v+GENFAIL"; fi
  echo "$f validate=$v secs=$(echo "$(date +%s.%N) - $start" | bc)"
done
