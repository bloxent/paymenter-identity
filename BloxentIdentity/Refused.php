<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use RuntimeException;

/** Something that must not go on. The message is a word of lang/t.php for customers, or a sentence for the owner. */
class Refused extends RuntimeException {}
