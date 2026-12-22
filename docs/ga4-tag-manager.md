# Counting plays with GA4 (Site Kit and Tag Manager)

This guide measures one thing: **was the player started** (the `puhuri_play` event). GA4 adds the page address to the event by itself (`page_location`), so the reports show on which posts the player is used.

The block needs no changes. The player is the browser's own `<audio>` element, and its `play` event is caught on the document in the capture phase. `play` does not bubble, so the listener's third parameter `true` is required.

## Before you start

- Site Kit is installed, and Google Analytics (GA4) and Tag Manager are connected.
- The Tag Manager container loads on the pages (Site Kit takes care of this).

## 1. Custom HTML tag

Tag Manager: **Tags > New > Custom HTML**. Trigger *All Pages* (or *DOM Ready*).

```html
<script>
document.addEventListener('play', function (e) {
  if (!e.target.closest || !e.target.closest('.puhuri-player')) return;
  if (e.target.dataset.puhuriTracked) return; // first play only, not pause and resume
  e.target.dataset.puhuriTracked = '1';
  window.dataLayer.push({ event: 'puhuri_play' });
}, true); // capture: play does not bubble
</script>
```

Name it for example `Puhuri: play listener`.

## 2. Custom Event trigger

Tag Manager: **Triggers > New > Custom Event**, event name `puhuri_play`. Name it for example `Puhuri: puhuri_play`.

## 3. GA4 event tag

Tag Manager: **Tags > New > Google Analytics: GA4 Event**.

- Measurement ID: the same as Site Kit's GA4 property.
- Event name: `puhuri_play`
- Trigger: `Puhuri: puhuri_play` from step 2.

## 4. Publish and check

1. In Tag Manager's **Preview** mode: open a post and press Listen and then play. Tag Assistant must show the `puhuri_play` event, and both tags fire.
2. **Submit/Publish** in Tag Manager.
3. GA4 > **Realtime**: the event shows at once. In **Reports > Engagement > Events** it appears after about a day.

## Notes

- The event is recorded once per player per page load (the `puhuriTracked` flag). Pause and resume does not make a new event.
- Without Tag Manager the same works with the listener in the theme and `gtag('event', 'puhuri_play')` in place of the `dataLayer.push` line (Site Kit's gtag is enough).
