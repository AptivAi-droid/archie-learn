// Read-aloud using the device's own voice (Web Speech API). Nothing is recorded or sent anywhere.
// If the device has no voice, the buttons are simply not shown; the text is always on screen.
import { h } from './ui.js';

export function canSpeak() {
  return 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
}

export function stopSpeaking() {
  if (canSpeak()) window.speechSynthesis.cancel();
}

export function speak(text) {
  if (!canSpeak()) return;
  stopSpeaking();
  const u = new window.SpeechSynthesisUtterance(text);
  u.lang = 'en-ZA';
  u.rate = 0.85;
  window.speechSynthesis.speak(u);
}

// A "Read to me" button, or nothing when read-aloud is off, unavailable or not allowed here.
export function speakButton(text, allowed, label = 'Read to me') {
  if (!allowed || !canSpeak()) return null;
  return h('button', { type: 'button', class: 'btn speak', onclick: () => speak(text) }, label);
}
