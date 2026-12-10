<?php

namespace Database\Seeders;

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Post;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    // Local development sign-in only. Never reuse anywhere real.
    private const DEMO_PASSWORD = 'daystack-demo-2026';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoSeeder only runs in the local and testing environments.');
        }

        $ada = $this->person('ada', 'ada@daystack.test', 'Ada Okafor', 'Lives in Cairo with a cat called Simsim. Writes here at night, when the street goes quiet.', 'Africa/Cairo');
        $grace = $this->person('grace', 'grace@daystack.test', 'Grace Lindqvist', 'Teaches year four in Brighton. Sea swims, library books and far too much tea.', 'UTC');

        Follow::create(['follower_id' => $grace->id, 'following_id' => $ada->id]);
        Follow::create(['follower_id' => $ada->id, 'following_id' => $grace->id]);

        // Ada. Her first Public, first Friends and first Private entries (by id) carry the comments and the revision.
        $corniche = $this->post($ada, ['published_at' => now(), 'mood' => '😊 happy', 'music' => 'Fairuz, Kifak Inta',
            'body_md' => "First properly warm evening of the year. I walked home along the Corniche instead of taking the microbus, and the whole river smelled of grilled corn.\n\nBought guavas from the man by the bridge. He gave me an extra one for the road. Mum called while I was eating it and I told her about my day with my mouth full."]);
        $interview = $this->post($ada, ['visibility' => Visibility::Friends, 'published_at' => now()->subDay(), 'mood' => '😬 nervous',
            'body_md' => "Interview on Thursday for the library job. Only telling the people on my friends list, because if I do not get it I would rather not explain it to the whole building.\n\nPractised my answers out loud to Simsim. She was not impressed."]);
        $sleepless = $this->post($ada, ['visibility' => Visibility::Private, 'published_at' => now()->subDay(), 'mood' => '😔 lonely',
            'body_md' => 'Could not sleep again so I am writing this at three in the morning. The flat is too quiet since Dad moved back to Alexandria.']);
        $engaged = $this->post($ada, ['visibility' => Visibility::Friends, 'published_at' => now()->subDays(4), 'mood' => '🎉 excited', 'music' => 'Amr Diab, Tamally Maak',
            'body_md' => "My little sister Mona is engaged! He asked her at the top of the Cairo Tower, which is very him.\n\nThe whole family has been on the phone for two days."]);
        $this->post($ada, ['visibility' => Visibility::Private, 'published_at' => now()->subDays(6), 'mood' => '😰 anxious',
            'body_md' => 'Money is tight this month and I keep pretending it is not. Rent first, then the electricity, then we will see.']);
        $this->post($ada, ['published_at' => now()->subDays(2), 'mood' => '🤔 thoughtful',
            'body_md' => "Rearranged the bookshelf by colour. It looks lovely and now I cannot find anything.\n\nFound a postcard from my grandmother inside an old atlas. Her handwriting still makes me smile."]);
        $this->post($ada, ['published_at' => now()->subDays(9), 'mood' => '😇 peaceful', 'music' => 'Umm Kulthum, Enta Omri',
            'title' => 'Friday lunch with the whole family',
            'body_md' => "Molokhia, rice and far too much bread. My cousins argued about football for an hour and nobody won.\n\nFell asleep on the sofa with the radio on. The best kind of Friday."]);
        $this->post($ada, ['visibility' => Visibility::Friends, 'published_at' => now()->subDays(12), 'mood' => '🙃 silly',
            'body_md' => "Tried to bake bread from a video. It came out flat, and hard enough to hold a door open.\n\nAte it anyway with cheese and olives. Trying again on Saturday."]);

        // Grace. Her first Public entry is the titled one.
        $this->post($grace, ['published_at' => now()->subDays(2), 'mood' => '🤩 amazed', 'music' => 'Joni Mitchell, River',
            'title' => 'The sea was freezing and I loved it',
            'body_md' => "Went in at seven, before school. Eleven degrees, according to the man with the thermometer who swims every day of the year.\n\nI lasted four minutes and shouted the whole time. Felt brand new all morning."]);
        $this->post($grace, ['published_at' => now()->subDays(3), 'mood' => '😴 tired',
            'body_md' => 'Parents evening ran until half past eight. Thirty conversations, thirty versions of the same worry, and every one of them about a child who is doing fine.']);
        $this->post($grace, ['published_at' => now(), 'mood' => '😌 content',
            'body_md' => "Rainy afternoon. Soup on the stove, a library book I have renewed three times, and the radiator finally working.\n\n- finished the book\n- did not finish the marking\n- called Gran"]);
        $this->post($grace, ['visibility' => Visibility::Friends, 'published_at' => now()->subDay(), 'mood' => '😢 sad', 'music' => 'Nick Drake, Northern Sky',
            'body_md' => 'Biscuit, the class guinea pig, died over the weekend. I have to tell twenty eight children on Monday and I have no idea how.']);
        $this->post($grace, ['visibility' => Visibility::Friends, 'published_at' => now()->subDays(5), 'mood' => '😤 frustrated',
            'body_md' => 'The head wants a new reading scheme by half term. We only just learned the old one.']);
        $this->post($grace, ['visibility' => Visibility::Private, 'published_at' => now()->subDays(4), 'mood' => '😕 confused',
            'body_md' => 'Tom texted again. I still do not know if I want to see him, or if I just miss having someone to text.']);
        $this->post($grace, ['visibility' => Visibility::Private, 'published_at' => now()->subDays(10),
            'body_md' => "Things I want this winter:\n\n1. Swim every Saturday\n2. Read a book a week\n3. Sleep before eleven"]);
        $this->post($grace, ['published_at' => now()->subDays(11), 'mood' => '🥰 loved',
            'body_md' => 'Gran turned ninety today. She wore the paper crown all afternoon and told the story about the dance hall twice.']);

        // Only their writer ever sees these.
        $this->post($ada, ['status' => PostStatus::Draft, 'title' => 'Letter to Samir, not sending it',
            'body_md' => 'Some things I wanted to say before you left for Dubai, and never did.']);
        $this->post($ada, ['published_at' => now()->addDays(7), 'title' => 'For my birthday',
            'body_md' => 'A note for future me, to open on my birthday. I hope you finally fixed the balcony door.']);
        $this->post($grace, ['status' => PostStatus::Draft,
            'body_md' => 'Half an idea for a story about a lighthouse keeper who hates the sea.']);

        // Grace reads and answers Ada's Friends entries.
        $this->comment($interview, $ada, 'Note to self: iron the blue shirt on Wednesday night.');
        $this->comment($interview, $grace, 'You will be wonderful. Call me the minute you are out.');
        $this->comment($engaged, $grace, 'Congratulations to Mona! Tell her a teacher in Brighton is cheering.');
        // One edit of a published entry gives it a single revision.
        $sleepless->update(['body_md' => $sleepless->body_md."\n\nLater: made mint tea, opened the window, felt a bit better."]);

        // A short public conversation with a reply.
        $first = $this->comment($corniche, $grace, 'Grilled corn by the river sounds perfect. Our seafront only smells of chips this week.');
        $this->comment($corniche, $ada, 'Come in April and I will walk you along the whole Corniche.', $first);

        // Three tasks each; the first is done today (in the owner's own day).
        foreach ([$ada->id => ['Water the balcony plants', 'Call Auntie Nadia back', 'Buy a card for Mona'],
            $grace->id => ['Mark the spelling tests', 'Return the library books', 'Book the boiler service']] as $userId => $bodies) {
            foreach ($bodies as $i => $body) {
                $task = new Task(['body' => $body]);
                $task->user_id = $userId;
                if ($i === 0) {
                    $task->done_at = now();
                }
                $task->save();
            }
        }
    }

    private function person(string $username, string $email, string $name, string $bio, string $timezone): User
    {
        $user = new User(['name' => $name, 'username' => $username, 'email' => $email, 'password' => self::DEMO_PASSWORD,
            'bio' => $bio, 'timezone' => $timezone]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function post(User $author, array $fields): Post
    {
        $post = new Post($fields + ['status' => PostStatus::Published, 'visibility' => Visibility::Public]);
        $post->author_id = $author->id; // not fillable
        $post->save();

        return $post;
    }

    private function comment(Post $post, User $author, string $body, ?Comment $parent = null): Comment
    {
        $comment = new Comment(['post_id' => $post->id, 'parent_id' => $parent?->id, 'body_md' => $body]);
        $comment->author_id = $author->id;
        $comment->save();

        return $comment;
    }
}
