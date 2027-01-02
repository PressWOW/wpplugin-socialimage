---
max_tokens: 128
---
Write a short, attention-grabbing social image headline for this content.

Rules:
- Max 80 characters.
- Clear, specific, and shareable.
- Match the article topic closely.
- No quotes, hashtags, emojis, or explanations.

Return only the headline text.

<CurrentPostTitle>%post_title%</CurrentPostTitle>
<CurrentPostKeywords>%post_keywords%</CurrentPostKeywords>
<CurrentPostExcerpt>%post_excerpt%</CurrentPostExcerpt>
<CurrentPostContent>
%post_content%
</CurrentPostContent>
