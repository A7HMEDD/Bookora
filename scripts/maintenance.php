<?php
if(PHP_SAPI!=='cli')exit(1);require __DIR__.'/../app/core.php';atomic(fn()=>reconcile());echo "Reservation queue checked.\n";
