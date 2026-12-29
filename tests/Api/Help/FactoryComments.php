<?php

namespace ShmuelAKam\Greenjeans\Tests\Api\Help;

use ShmuelAKam\Greenjeans\Api\Data\API_Comment;

/**
 *
 * @author shmuel
 *
 */
class FactoryComments extends FactoryBase
{
    /** @var array <array <string, string>> */
    public const TEST_COMMENTS = [
        [ 'title' => 'Boring!',        'comment' => 'How absolutely boring' ],
        [ 'title' => 'Why?',           'comment' => 'Who wrote this crap.' ],
        [ 'title' => 'Seriously',      'comment' => 'Whoa. Seriously?' ],
        [ 'title' => 'Not really',     'comment' => 'Fascinating' ],
        [ 'title' => 'Not news',       'comment' => 'NYT Best-seller list.' ],
        [ 'title' => 'What a bother',  'comment' => "No, just No. Don't bother." ],
        [ 'title' => 'Mind boggling',  'comment' => 'Behold this most profound document. It shall boggle your mind.' ],
        [ 'title' => 'Hard pass',      'comment' => 'I want those five minutes of my life back.' ],
        [ 'title' => 'Groundbreaking', 'comment' => 'Truly revolutionary, if you have never read anything before.' ],
        [ 'title' => 'Wait, what?',    'comment' => 'I read it three times and still have no idea what the point is.' ],
        [ 'title' => 'TL;DR',          'comment' => 'This could have been a single sentence.' ],
        [ 'title' => 'So edgy',        'comment' => 'Careful not to cut yourself on that scorching hot take.' ],
        [ 'title' => 'Masterpiece',    'comment' => 'Put it in the Louvre. Actually, put it in the shredder.' ],
        [ 'title' => 'Zero effort',    'comment' => 'Feels like this was typed out in thirty seconds before a deadline.' ],
        [ 'title' => 'Yawn',           'comment' => 'Great cure for insomnia, worked immediately.' ],
        [ 'title' => 'Obvious much?',  'comment' => 'In other news, water is wet.' ],
        [ 'title' => 'Skip it',        'comment' => 'Save yourself the click and just move on.' ],
        [ 'title' => 'Confused',       'comment' => 'Did an AI hallucinate this entire paragraph?' ],
        [ 'title' => 'Overhyped',      'comment' => 'All that buildup for literally nothing.' ],
        [ 'title' => 'Pure comedy',    'comment' => "I can't tell if this is satire or genuinely terrible." ],
        [ 'title' => 'Bold claim',     'comment' => 'Source: trust me, bro.' ],
        [ 'title' => 'Amazing',        'comment' => 'Amazing how someone used so many words to say nothing.' ],
        [ 'title' => 'Nope',           'comment' => 'I stopped reading halfway through the first sentence.' ],
        [ 'title' => 'Peak fiction',   'comment' => 'Great fantasy piece, very imaginative.' ],
        [ 'title' => 'Cringe',         'comment' => 'My eyes actually rolled out of my head.' ],
        [ 'title' => 'Unbelievable',   'comment' => 'Literally unbelievable. As in, I do not believe it.' ],
        [ 'title' => 'Bravo',          'comment' => 'Slow clap for managing to miss the point entirely.' ],
        [ 'title' => 'Next!',          'comment' => 'Throw this one straight into the recycling bin.' ],
        [ 'title' => 'Deep thoughts',  'comment' => 'About as deep as a puddle in the desert.' ],
        [ 'title' => 'Why bother?',    'comment' => "Someone got paid to write this and I'm reading it for free." ],];

    /**
     * @var array <array <string, string>> Current array of comments that this
     * run of the factory works with. Is reset every time the factory is gotten
     * from the factory-factory.*/
    private array $currentComments;

    protected function __construct()
    {
        // Comments are a type of sub-object. So they get deleted together with
        // the object they refer to. No need for a shredder.

        parent::__construct(ShredderDummy::class);

        $this->resetFactory();
    }

    public function __destruct()
    {
        parent::__destruct();
    }

    public function resetFactory(): void
    {
        $this->currentComments = self::TEST_COMMENTS;
    }

    public function makeRandomComment(string $title = ''): API_Comment
    {
        // Create values for comment.

        $commentKey   = array_rand($this->currentComments, 1);
        $commentArray = $this->currentComments [$commentKey];
        $createdAt    = (string) time();

        // Manage array of comments, so that comments are not repeated in a
        // regular run. The factory is reset every time getFactory is called.

        unset($this->currentComments [$commentKey]);

        if (empty($this->currentComments))
        {
            $this->resetFactory();
        }

        // Optional title, used for creating runs of title values: com-1, com-2, com-3,....

        if ($title != '')
        {
            $commentArray['title'] = $title;
        }

        return new API_Comment($commentArray['comment'], $createdAt, $commentArray['title']);
    }

    /**
     * @param  int    $size  Size of array
     * @param  string $title Optional name for events, to create run of values.
     * @return array <API_Comment>
     */
    public function makeRandomArray(int $size, string $title = ''): array
    {
        $comments     = [];
        $commentTitle = '';

        for ($i = 0; $i < $size; $i++)
        {
            if ($title != '')
            {
                $commentTitle = "$title-$i";
            }

            $comments [] = $this->makeRandomComment($commentTitle);
        }

        return $comments;
    }
}
