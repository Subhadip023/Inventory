import React from 'react';

const CardContainer = ({ children, className = '' }) => {
    return (
        <div className={`overflow-x-auto m-auto bg-white dark:bg-gray-800 shadow-lg rounded-lg p-4 sm:p-5 ${className}`}>{children}</div>

    );
}

export default CardContainer;
