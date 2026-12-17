<?php
/** A message that is safe and useful to show the person. */
class UserError extends Exception {}
/** Problems talking to the UniFi controller. */
class UnifiError extends UserError {}
