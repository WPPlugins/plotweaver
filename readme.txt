=== PlotWeaver ===
Contributors: plotweaver
Tags: text to speech, audio, accessibility, podcast, african languages
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let readers listen to your posts in Yorùbá, Hausa, Igbo, Nigerian Pidgin, Nigerian English and many more African languages.

== Description ==

PlotWeaver adds a "Listen to this article" player to your posts, voiced by natural voices from PlotWeaver, the speech AI built for African languages.

* **Read in the language you write in.** Yorùbá with its tone marks, Hausa, Igbo, Nigerian Pidgin and Nigerian English, plus many more African languages such as Swahili, Twi, Ewe, Amharic, Zulu and Wolof. Each post can use its own language.
* **Natural voices, or your own.** Choose a built-in voice, or a voice you cloned in the PlotWeaver app.
* **Made once, played from your site.** The audio is made when a post is published, saved in your media folder and played from your own site. Readers never wait for it to be generated.
* **Only changes are voiced again.** Each post is split into parts. When you edit a paragraph, only that part is voiced again, so updates cost little.
* **Works in the background.** Long posts are voiced a few parts at a time with WP-Cron, so publishing stays fast.
* **A clean player.** The same player as in the PlotWeaver app: the voice's orb moving with the voice, a seek bar across the whole article, and the time. It follows light and dark themes and works with the keyboard.
* **Your choice where it goes.** Above or below posts, or only where you add the `[plotweaver_player]` shortcode.

Numbers, money and dates are read as words (₦25,000 is read "twenty-five thousand naira").

You need a PlotWeaver account and an API key. Speech is billed to your PlotWeaver account by the character; see [pricing](https://www.plotweaver.app/pricing).

== External services ==

This plugin connects to the PlotWeaver API (https://api.plotweaver.app), run by PlotWeaver, to turn your posts into speech.

* **What is sent, and when:** when a post is published or updated (or you press Make audio), the post's title and text, the language and the chosen voice are sent to the API with your API key. On the settings page and the post editor, the plugin also asks the API for the list of languages and voices.
* **What comes back:** the audio, which is saved in your site's uploads folder (`wp-content/uploads/plotweaver/`). Your readers' browsers play it from your site and never contact PlotWeaver.
* Nothing about your visitors is sent to PlotWeaver.

PlotWeaver [terms of service](https://www.plotweaver.app/terms) and [privacy policy](https://www.plotweaver.app/privacy).

== Installation ==

1. Install and activate the plugin.
2. Create an API key in the [PlotWeaver app](https://app.plotweaver.app) under API Keys.
3. In WordPress, open Settings > PlotWeaver, paste the key, and choose the language of your posts and a voice.
4. Publish or update a post. Its audio is ready within a minute or two, and the player appears on the post.

To keep the key out of the database, add `define( 'PLOTWEAVER_API_KEY', 'pw_prod_...' );` to `wp-config.php` instead.

== Frequently Asked Questions ==

= How long does it take? =

A typical article is ready within a few minutes of publishing. The PlotWeaver box on the post's edit screen shows the progress.

= What if my site gets few visitors? =

WP-Cron runs when your site gets visits. On a quiet site, press Make audio in the post's PlotWeaver box to start at once, or set up a real cron job for WordPress.

= Can I turn audio off for one post? =

Yes. In the post's PlotWeaver box, set "Audio for this post" to Off. You can also turn it on for a post type that is otherwise off.

= Can a post be in a different language? =

Yes. Choose the language in the post's PlotWeaver box.

= What happens to the audio when I edit a post? =

Readers keep hearing the earlier audio until the new version is ready. Only the changed parts are voiced again, and parts no longer used are deleted.

= Where are the files, and what happens when I delete the plugin? =

In `wp-content/uploads/plotweaver/<post id>/`. Deleting a post deletes its audio. Deleting the plugin removes its settings, its data and all its audio files.

= Can I change the text that is read? =

Developers can use the `plotweaver_post_text` filter.

== Screenshots ==

1. The player on a post.
2. Settings > PlotWeaver.
3. The PlotWeaver box on the post edit screen.

== Changelog ==

= 0.1.0 =
* First release.
