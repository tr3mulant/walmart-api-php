#!/bin/sh
# usage: gen.sh <layout A|B> <outdir>
# A: per-API invoker Walmart\<Api>; B: shared invoker Walmart, Api\, Model\<Api>\
L=$1; OUT=$2; mkdir -p $OUT; S=$(cd "$(dirname "$0")" && pwd)
for a in auth items inventory feeds settings orders; do
  A=$(echo $a | sed 's/./\U&/')
  if [ $L = A ]; then P="--invoker-package Walmart\\$A"; else P="--invoker-package Walmart --api-package Api --model-package Model\\$A"; fi
  docker run --rm -u $(id -u) -v $S:$S openapitools/openapi-generator-cli:v7.28.0 generate -g php-nextgen \
    -i $S/prepped/$a.json -o $OUT/$A $P --openapi-normalizer KEEP_ONLY_FIRST_TAG_IN_OPERATION=true \
    --additional-properties variableNamingConvention=camelCase,enumUnknownDefaultCase=true > $OUT/log-$A.txt 2>&1 || echo "$a FAIL"
done
