@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-force-black dark:focus:border-force-black focus:ring-force-black dark:focus:ring-force-black rounded-md shadow-sm']) }}>
