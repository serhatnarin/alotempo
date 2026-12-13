/**
 * JsSIP's published typings extend Node's generic EventEmitter from
 * 'events' (bundled at runtime by the 'events' package). Load only that
 * declaration so Node's globals stay out of browser code.
 */
/// <reference types="node/events" />
